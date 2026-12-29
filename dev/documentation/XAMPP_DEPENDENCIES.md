# Dependencias del paquete en XAMPP

Los paquetes nuevos usan YAK Pro y PHP normal. Extra? el ZIP completo dentro de una carpeta de htdocs y conserv? license.lic. No requieren instalar PHPBolt, habilitar Sodium, instalar YAK Pro/PHP-Parser, ejecutar Composer, cambiar php.ini ni modificar Apache para la protecci?n o licencia.

## Qu? incluye el ZIP

- includes/backend/vendor/sodium_compat: implementaci?n PHP de Ed25519, autoloaders, fuentes y licencia ISC.
- includes/backend/vendor/random_compat: dependencia declarada compatible con PHP 7+, fuentes/metadatos y licencia MIT; usa el generador aleatorio incorporado en PHP.
- includes/backend/vendor/dependencies.json: versiones, commits y SHA-256 de todos los archivos de esas bibliotecas.
- includes/config/private/check-runtime.php: verificador independiente de PHP/extensiones y una firma Ed25519 de referencia; no inicia el CMS, scheduler ni SQL.
- Configuraciones limpias, metadata writable.paths.json, cach?s/logs vac?os, carpeta plugins y schemas del instalador.

YAK Pro y PHP-Parser se usan ?nicamente al generar el paquete en el equipo del propietario. El sitio ofuscado no los necesita en ejecuci?n. El constructor verifica tambi?n la licencia extra?da del ZIP con PHP -n y exclusivamente las bibliotecas incluidas.

## Dependencias propias del CMS

El build actual apunta a PHP 7.4 y se verifica con 7.4.33. Conserv? las extensiones que ya usa la aplicaci?n: cURL, GD, mbstring, SimpleXML, JSON, session, OpenSSL, ZIP y PDO, m?s el driver SQL Server/ODBC compatible con la conexi?n elegida. No cambies el driver autom?ticamente. XAMPP, SQL Server y el driver nativo del sistema son infraestructura y no se incluyen en el ZIP.

Desde PowerShell, ajustando tu carpeta:

```powershell
& 'C:\xampp\php\php.exe' 'C:\xampp\htdocs\MiCMS\includes\config\private\check-runtime.php'
```

El checker muestra resultados booleanos y utiliza Sodium nativo si ya est? habilitado; de lo contrario usa PHP incluido en el ZIP. Verificar dependencias no instala ni ejecuta operaciones de base de datos.

## Instalar con la licencia

Abr? /MiCMS/install/ usando el hostname firmado y carg? el mismo license.lic del paquete. Una licencia localhost permite http://localhost/MiCMS/. Configur? tus propios servicios/credenciales y comprob? que las rutas internas y license.lic devuelven 403. Para tareas protegidas por CLI, defin? WEBSITE_LICENSE_HOST con el hostname firmado.

Los ZIP anteriores con PHPBolt conservan sus requisitos anteriores. Regeneralos para usar YAK Pro. La migraci?n no modifica configuraciones existentes de XAMPP.
