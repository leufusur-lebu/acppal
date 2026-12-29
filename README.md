# ACPPAL

Sistema para autorizar las faenas de carga de combustible en el Puerto Pesquero Artesanal de Lebu,
según la resolución C.P. LEB. Ordinario N° 12.600 (Capitanía de Puerto de Lebu) y su formulario Anexo A.
Cubre solo el proceso de autorización: no incluye inventario ni pagos.

## Flujo

| Estado | Quién lo mueve | Qué significa |
| --- | --- | --- |
| Enviada | Armador o capitán, desde el portal | La Capitanía la revisa |
| Observada | Capitanía (con motivo) | Vuelve al solicitante para corregir y reenviar |
| Rechazada | Capitanía (con motivo) | Termina |
| Autorizada | Capitanía | El proveedor la ve como **Pendiente** |
| En faena | Capitán o armador | Registra COMEX (VHF 16 o teléfono) |
| Suspendida | Administración (con motivo) | Se reanuda o se cancela |
| Terminada | Proveedor | Marca el fin de la carga; el capitán registra FINEX |
| Cancelada | Solicitante antes de la faena, o Administración si estaba suspendida | Termina |

Reglas que aplica el sistema: posición abarloada máxima 3.ª, declaración de seguridad y responsable de
vigilancia obligatorios para enviar, inscripción SEC de la empresa vigente y al menos un camión
con sus documentos al día para autorizar, camión elegido por el proveedor para comenzar, y aviso a la
Capitanía de otras faenas autorizadas en el mismo horario (el puerto aún no define sitios).
Cada cambio de estado queda en el historial con usuario, fecha y motivo.

La lógica está en `app/Enums/EstadoSolicitud.php` (transiciones y roles) y `app/Models/Solicitud.php`.

## Quién ingresa y cómo

- **Armadores y capitanes** no tienen cuenta. En el portal público (`/`) ingresan su RUT; la primera vez
  indican su nombre, si son armador o capitán y la matrícula. Con un captcha simple pasan al formulario del Anexo A.
  Las siguientes veces basta el RUT: el sistema muestra sus matrículas para elegir o permite ingresar otra.
  El control se lleva por matrícula: con su RUT ven y gestionan las solicitudes de sus matrículas
  (corregir una observada, cancelar, COMEX y FINEX).
- **Proveedores** entran en `/proveedores` con el RUT de la empresa y contraseña. Se registran solos en
  `/proveedores/registro` (empresa, representante, correo, teléfono y contraseña) y luego ingresan sus vehículos con
  los documentos que exige la resolución (A.2): inscripción SEC del camión, revisión técnica y certificado de extintores.
  Cada vehículo queda pendiente hasta que la Administración lo aprueba o lo rechaza con un motivo, en la pantalla
  **Proveedores**. Al cambiar un documento vuelve a quedar pendiente. La inscripción
  SEC de la empresa se envía aparte y también la aprueba la Administración. Un camión con algo vencido no se puede
  enviar, pero no bloquea a los demás: con la faena autorizada, el proveedor elige la patente entre las que están al día.
  Una empresa que se registró sola aparece en el formulario de solicitudes desde que se aprueba su inscripción SEC.
  Si la Administración ya había registrado la empresa, le crea el acceso en **Cuentas**.
- **Capitanía y Administración** ingresan con correo y contraseña (`/login`), creados por la administración.

## Desarrollo

Requiere PHP 8.3 o superior (el hosting de Leufusur usa 8.4), Composer y Node.

```sh
composer install
cp .env.example .env && php artisan key:generate
touch database/database.sqlite
php artisan migrate --seed   # cuentas demo: capitania@, administracion@, proveedor@acppal.test (clave "password"); RUT demo 11.111.111-1; RUT del proveedor demo 76.123.456-0
npm install && npm run build
composer run dev
php artisan test
```

## Despliegue en Dokploy (leufusur.com/ACPPAL)

La imagen es la misma de Leufusur (`Dockerfile` + `docker/`): PHP 8.4-FPM y nginx, con SQLite en un volumen.
Al arrancar, `docker/start.sh` aplica las migraciones y cachea la configuración.

1. En el proyecto de Dokploy, crear una **Application** desde el repositorio `leufusur-lebu/acppal`,
   rama `main`, build type **Dockerfile**.
2. **Environment**:
   ```
   APP_NAME=ACPPAL
   APP_ENV=production
   APP_DEBUG=false
   APP_KEY=base64:...          # generar con: php artisan key:generate --show
   APP_URL=https://leufusur.com/ACPPAL
   APP_PREFIX=ACPPAL
   ASSET_URL=/ACPPAL
   DB_CONNECTION=sqlite
   DB_DATABASE=/var/www/storage/app/db/database.sqlite
   SESSION_DRIVER=database
   TURNSTILE_SITE_KEY=         # opcional: sin claves se usa la suma simple
   TURNSTILE_SECRET_KEY=
   ```
3. **Volumes**: montar un volumen en `/var/www/storage/app/db` para que la base y los documentos de los
   vehículos (`documentos/`, ver `DOCUMENTOS_RUTA`) sobrevivan a cada deploy. Conviene respaldar esa carpeta completa.
4. **Domains**: host `leufusur.com`, path `/ACPPAL`, puerto del contenedor `80`, **sin** quitar el prefijo
   (Strip Path desactivado): la app ya espera las rutas con `/ACPPAL`.
5. Primer deploy y luego, en la terminal del contenedor:
   `php artisan acppal:crear-admin correo@dominio.cl "Nombre"` (muestra una contraseña temporal).
   Desde la pantalla **Cuentas** se crean las cuentas de Capitanía y proveedores.

Alternativa más simple: publicarla en un subdominio (por ejemplo `acppal.leufusur.com`) y dejar `APP_PREFIX` y `ASSET_URL` vacíos.

## Captcha

Sin claves, el portal pide una suma simple. Para producción, crear un widget en
[Cloudflare Turnstile](https://dash.cloudflare.com/?to=/:account/turnstile) para `leufusur.com`
y poner `TURNSTILE_SITE_KEY` y `TURNSTILE_SECRET_KEY`.
