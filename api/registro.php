<?php
/* DEUX — recibe los eventos del sitio y los guarda. Solo escribe: nunca devuelve datos.
   Acciones: visita | formulario | registro | carrito | pedido */
declare(strict_types=1);
ini_set('display_errors', '0');
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');

function salir(int $codigo, bool $ok): void {
  http_response_code($codigo);
  echo json_encode(['ok' => $ok]);
  exit;
}
function txt($v, int $max): string {
  if (!is_string($v) && !is_int($v)) return '';
  $v = preg_replace('/[\x00-\x1F\x7F]+/u', ' ', (string)$v) ?? '';
  $v = trim($v);
  return preg_match('/^.{0,' . $max . '}/us', $v, $m) ? $m[0] : '';
}
function uuid($v): string {
  return is_string($v) && preg_match('/^[0-9a-f]{8}(-[0-9a-f]{4}){3}-[0-9a-f]{12}$/', $v) ? $v : '';
}
/* Número listo para WhatsApp: 0981 123 456 → 595981123456 */
function whatsapp(string $tel): string {
  $d = preg_replace('/\D/', '', $tel);
  if (strpos(ltrim($tel), '+') === 0) {
    return strpos($d, '5950') === 0 ? '595' . substr($d, 4) : $d;
  }
  if (strpos($d, '00') === 0) return substr($d, 2);
  if (strpos($d, '5950') === 0) return '595' . substr($d, 4);
  if (preg_match('/^09\d{8}$/', $d)) return '595' . substr($d, 1);
  if (preg_match('/^9\d{8}$/', $d)) return '595' . $d;
  return $d;
}
/* Actualiza; si no existe, inserta; si otro pedido insertó en el medio, actualiza. */
function guardar(PDO $db, string $tabla, string $pk, string $id, array $cambios, array $alta): void {
  $set = implode(', ', array_map(function ($c) { return "$c = ?"; }, array_keys($cambios)));
  $up = $db->prepare("UPDATE $tabla SET $set WHERE $pk = ?");
  $valores = array_merge(array_values($cambios), [$id]);
  $up->execute($valores);
  if ($up->rowCount() > 0) return;
  $fila = array_merge([$pk => $id], $alta, $cambios);
  $cols = implode(', ', array_keys($fila));
  $marcas = implode(', ', array_fill(0, count($fila), '?'));
  try {
    $db->prepare("INSERT INTO $tabla ($cols) VALUES ($marcas)")->execute(array_values($fila));
  } catch (PDOException $e) {
    if ($e->getCode() !== '23000') throw $e;
    $up->execute($valores);
  }
}

if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') salir(405, false);
// Solo se aceptan pedidos hechos desde el propio sitio
$origen = $_SERVER['HTTP_ORIGIN'] ?? '';
$partes = parse_url($origen);
$host = ($partes['host'] ?? '') . (isset($partes['port']) ? ':' . $partes['port'] : '');
if ($host === '' || strcasecmp($host, $_SERVER['HTTP_HOST'] ?? '') !== 0) salir(403, false);

$crudo = file_get_contents('php://input', false, null, 0, 20001);
if ($crudo === false || strlen($crudo) > 20000) salir(413, false);
$in = json_decode($crudo, true);
if (!is_array($in)) salir(400, false);

$vid = uuid($in['visitante'] ?? null);
$accion = $in['accion'] ?? '';
if ($vid === '' || !in_array($accion, ['visita', 'formulario', 'registro', 'carrito', 'pedido'], true)) salir(400, false);

$config = null;
foreach ([2, 3] as $n) {
  $ruta = dirname(__DIR__, $n) . '/deux-config.php';
  if (@is_file($ruta)) { $config = require $ruta; break; }
}
if (!is_array($config)) salir(503, false);

try {
  $db = new PDO($config['dsn'], $config['usuario'], $config['clave'], [
    PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
    PDO::ATTR_EMULATE_PREPARES => false,
    PDO::MYSQL_ATTR_FOUND_ROWS => true, // un UPDATE sin cambios también cuenta como encontrado
  ]);

  // Freno: 300 eventos por minuto por conexión
  $minuto = intdiv(time(), 60);
  $clave = hash_hmac('sha256', ($_SERVER['REMOTE_ADDR'] ?? '') . '|' . $minuto, (string)$config['clave']);
  $db->prepare('UPDATE limites SET cantidad = cantidad + 1 WHERE clave = ?')->execute([$clave]);
  $q = $db->prepare('SELECT cantidad FROM limites WHERE clave = ?');
  $q->execute([$clave]);
  $cant = $q->fetchColumn();
  $q->closeCursor();
  if ($cant === false) guardar($db, 'limites', 'clave', $clave, ['minuto' => $minuto, 'cantidad' => 1], []);
  elseif ((int)$cant > 300) salir(429, false);
  if (random_int(1, 100) === 1) $db->prepare('DELETE FROM limites WHERE minuto < ?')->execute([$minuto - 5]);

  $ahora = gmdate('Y-m-d H:i:s', time() - 3 * 3600); // Paraguay, UTC-3
  $idioma = in_array($in['idioma'] ?? '', ['es', 'pt', 'en'], true) ? $in['idioma'] : 'es';
  $pagina = txt($in['pagina'] ?? '', 100);

  // Todo evento deja constancia del visitante
  $cambios = ['ultima_visita' => $ahora, 'idioma' => $idioma];
  if ($accion === 'formulario') $cambios['formulario_visto'] = $ahora;
  guardar($db, 'visitantes', 'visitante_id', $vid, $cambios,
    ['primera_visita' => $ahora, 'visitas' => 0, 'pagina_entrada' => $pagina]);
  if ($accion === 'visita') {
    $db->prepare('UPDATE visitantes SET visitas = visitas + 1 WHERE visitante_id = ?')->execute([$vid]);
  }

  if ($accion === 'registro') {
    $nombre = txt($in['nombre'] ?? '', 80);
    $apellido = txt($in['apellido'] ?? '', 80);
    $tel = txt($in['telefono'] ?? '', 40);
    $digitos = strlen(preg_replace('/\D/', '', $tel));
    if ($nombre === '' || $apellido === '' || $digitos < 8 || $digitos > 15) salir(422, false);
    $acepta = ($in['acepta_mensajes'] ?? false) === true;
    guardar($db, 'registros', 'visitante_id', $vid, [
      'nombre' => $nombre, 'apellido' => $apellido, 'telefono' => $tel,
      'whatsapp' => substr(whatsapp($tel), 0, 15),
      'acepta_mensajes' => $acepta ? 1 : 0,
      'acepta_texto' => $acepta ? txt($in['acepta_texto'] ?? '', 400) : null,
      'acepta_fecha' => $acepta ? $ahora : null,
      'idioma' => $idioma, 'pagina' => $pagina,
    ], ['creado' => $ahora]);
  }

  if ($accion === 'carrito' || $accion === 'pedido') {
    $cid = uuid($in['carrito'] ?? null);
    if ($cid === '' || !is_array($in['items'] ?? null)) salir(422, false);
    $q = $db->prepare('SELECT visitante_id, estado FROM carritos WHERE carrito_id = ?');
    $q->execute([$cid]);
    $previo = $q->fetch(PDO::FETCH_ASSOC);
    $q->closeCursor();
    if ($previo && $previo['visitante_id'] !== $vid) salir(403, false);
    // Un aviso atrasado no puede reabrir un pedido ya enviado
    if ($previo && $previo['estado'] === 'enviado' && $accion === 'carrito') salir(200, true);

    $lineas = [];
    foreach (array_slice($in['items'], 0, 40) as $i) {
      if (!is_array($i)) continue;
      $n = txt($i['nombre'] ?? '', 90);
      $cantidad = (int)($i['cantidad'] ?? 0);
      if ($n === '' || $cantidad < 1) continue;
      $molienda = txt($i['molienda'] ?? '', 30);
      $lineas[] = min($cantidad, 999) . ' x ' . $n . ($molienda !== '' ? " ($molienda)" : '');
    }
    $total = is_int($in['total'] ?? null) && $in['total'] >= 0 && $in['total'] <= 4000000000 ? $in['total'] : null;
    if (!$lineas && !$previo) salir(200, true);
    if (!$lineas) {
      $cambios = ['estado' => 'vaciado', 'actualizado' => $ahora]; // conserva qué había en el carrito
    } else {
      $cambios = ['estado' => $accion === 'pedido' ? 'enviado' : 'abierto',
        'detalle' => implode("\n", $lineas), 'total' => $total, 'actualizado' => $ahora];
      if ($accion === 'pedido') { $cambios['enviado'] = $ahora; $cambios['entrega'] = txt($in['entrega'] ?? '', 60); }
    }
    guardar($db, 'carritos', 'carrito_id', $cid, $cambios, ['visitante_id' => $vid, 'creado' => $ahora]);
  }
  salir(200, true);
} catch (Throwable $e) {
  error_log('deux registro.php: ' . $e->getMessage());
  salir(500, false);
}
