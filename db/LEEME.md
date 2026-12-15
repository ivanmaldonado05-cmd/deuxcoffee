# Base de datos del sitio — instalación en Hostinger

1. **Crear la base:** hPanel → Bases de datos → crear una base MySQL nueva. Anotá nombre, usuario y contraseña.
2. **Crear las tablas:** abrir phpMyAdmin de esa base → Importar → `db/schema.sql`.
3. **Cargar la clave:** copiar `db/deux-config.ejemplo.php` como `deux-config.php`, completarlo y subirlo
   con el Administrador de archivos a la carpeta que **contiene** a `public_html` (al lado, no adentro).
   El repo es público: este archivo no va nunca a GitHub.
4. **Probar:** abrir el sitio en una ventana de incógnito, completar el formulario, agregar un café y
   mirar en phpMyAdmin `vista_visitantes` y `carritos`.

Si se cambia el dominio del sitio, revisar que `deux-config.php` siga al lado de `public_html`.

## Qué se guarda
| Dónde | Qué |
|---|---|
| `registros` | Nombre, apellido, número (`whatsapp` = listo para enviar) y si aceptó mensajes |
| `visitantes` | Cada navegador que entra, haya completado el formulario o no |
| `carritos` | Productos, total y estado: `abierto`, `enviado` o `vaciado` |
| `vista_visitantes` | Quién completó el formulario y quién no |
| `vista_carritos_abandonados` | Carritos con 3 h sin actividad y sin pedido enviado |

- A quien tenga `acepta_mensajes = 0` no se le mandan recordatorios ni promos.
- `enviado` significa que tocó "Enviar pedido por WhatsApp"; no confirma que haya mandado el mensaje.
- `aviso_enviado` queda para el futuro envío automático por WhatsApp.
- En GitHub Pages no hay PHP: ahí el formulario aparece, pero no se guarda nada.
