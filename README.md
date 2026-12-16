# ACPPAL

Sistema para autorizar las faenas de carga de combustible en el Puerto Pesquero Artesanal de Lebu,
según la resolución C.P. LEB. Ordinario N° 12.600 (Capitanía de Puerto de Lebu) y su formulario Anexo A.
Cubre solo el proceso de autorización: no incluye inventario ni pagos.

## Flujo

| Estado | Quién lo mueve | Qué significa |
| --- | --- | --- |
| Borrador | Armador o capitán | Completa el Anexo A |
| Enviada | Armador o capitán | La Capitanía la revisa |
| Observada | Capitanía (con motivo) | Vuelve al solicitante para corregir y reenviar |
| Rechazada | Capitanía (con motivo) | Termina |
| Autorizada | Capitanía | El proveedor la ve como **Pendiente** |
| En faena | Capitán o armador | Registra COMEX (VHF 16 o teléfono) |
| Suspendida | Administración (con motivo) | Se reanuda o se cancela |
| Terminada | Proveedor | Marca el fin de la carga; el capitán registra FINEX |
| Cancelada | Solicitante antes de la faena, o Administración si estaba suspendida | Termina |

Reglas que aplica el sistema: posición abarloada máxima 3.ª, declaración de seguridad y responsable de
vigilancia obligatorios para enviar, autorización SEC del proveedor vigente para autorizar, y aviso a la
Capitanía de otras faenas autorizadas en el mismo horario (el puerto aún no define sitios).
Cada cambio de estado queda en el historial con usuario, fecha y motivo.

La lógica está en `app/Enums/EstadoSolicitud.php` (transiciones y roles) y `app/Models/Solicitud.php`.

## Roles

`armador`, `capitan`, `capitania`, `administracion`, `proveedor` (columna `rol` en `users`).
No hay registro público: los usuarios los crea la administración.

## Desarrollo

Requiere PHP 8.3 o superior (el hosting de Leufusur usa 8.4), Composer y Node.

```sh
composer install
cp .env.example .env && php artisan key:generate
touch database/database.sqlite
php artisan migrate --seed   # usuarios demo: armador@, capitan@, capitania@, administracion@, proveedor@acppal.test (clave "password")
npm install && npm run build
composer run dev
php artisan test
```

## Despliegue en leufusur.com/ACPPAL

1. Subir el proyecto fuera de la carpeta pública (por ejemplo `~/acppal`) y ejecutar
   `composer install --no-dev --optimize-autoloader` y `npm ci && npm run build`.
2. Publicar la carpeta `public` en la ruta `/ACPPAL`: un enlace simbólico `public_html/ACPPAL -> ~/acppal/public`
   en hosting compartido, o un `location /ACPPAL` en nginx si se despliega con Docker como Leufusur.
3. En `.env`: `APP_URL=https://leufusur.com/ACPPAL`, `APP_ENV=production`, `APP_DEBUG=false`,
   base de datos MySQL propia (no compartir tablas con Leufusur) y datos de correo.
4. `php artisan migrate --force` y `php artisan optimize`.
