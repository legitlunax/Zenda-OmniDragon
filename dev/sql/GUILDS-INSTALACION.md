# Guilds para WebEngine / MU Online

Ruta: `/usercp/guilds/`. El menú del UserCP ya incluye **Guilds**.

## Instalación

1. En SQL Server Management Studio, seleccionar la base de juego **MuOnline97D**, donde están `dbo.Guild`, `dbo.GuildMember` y `dbo.Character`.
2. Ejecutar [5 - WEBENGINE GUILDS.sql](./5%20-%20WEBENGINE%20GUILDS.sql). Se puede repetir: crea sólo las tablas e índices propios que no existen y no modifica datos del juego. No requiere ejecutar `dev/tools/db-update.php`.
3. Abrir el módulo con una cuenta que tenga personajes. El chat, las solicitudes, las invitaciones y la configuración web quedan disponibles.
4. La creación y las escrituras nativas están habilitadas en [guilds.json](../../includes/config/guilds.json), según lo solicitado. Verificar la sincronización de **GameServer / DataServer** según las indicaciones siguientes. No hace falta una migración adicional si las tablas del módulo ya están instaladas.

**No se ha aplicado esta migración a la base de producción automáticamente.**

## Sincronización con el juego

El DataServer de Louis MuEmu usado por esta instalación carga `Guild` y `GuildMember` desde MSSQL al iniciar y conserva esa información en memoria. Por eso una creación, ingreso, salida, expulsión o cambio de rango realizado desde la web queda persistido inmediatamente en las tablas nativas, pero se vuelve visible dentro del juego después de reiniciar DataServer y volver a conectar el personaje.

No se usa un bridge ni se envían paquetes al GameServer/DataServer. Realizar los cambios con las cuentas afectadas desconectadas y reiniciar DataServer durante una ventana de mantenimiento. Los personajes continúan perteneciendo a la guild porque la relación está guardada en `GuildMember`; el reinicio vuelve a cargarla. Si el administrador de procesos reinicia el conjunto completo de servicios, usar su secuencia normal y dejar que los GameServers vuelvan a conectarse al DataServer.

Con escrituras habilitadas, el módulo exige que todas las cuentas de la guild y la cuenta afectada estén desconectadas, bloquea las filas de estado durante la transacción y vuelve a validar permisos y cupos. Esto protege las operaciones SQL, pero no reemplaza la sincronización de cachés del servidor. Las transacciones de la web se serializan con `sp_getapplock`.

La política de admisión es **de la web**: el Guild Master conserva sus funciones dentro del juego. No se reemplazan las reglas ni los paquetes del GameServer.

## Funcionalidades

- Selector de personaje: cada personaje usa su guild real, no una guild por cuenta.
- Crear guild: nombre de 2 a 8 letras/números, tres emblemas nativos, descripción y admisión libre por defecto o por invitación/aprobación. El creador queda como Guild Master (128). Requiere nivel 100 configurable, cuenta desconectada y personaje sin guild; no cobra Zen. Valida duplicados y crea guild, miembro, configuración e historial en una misma transacción. Usa el IDENTITY nativo de `Guild.Number`, verificado en esta instalación.
- Mi guild: emblema 8×8, master, integrantes, rangos, niveles, resets, puntuación, Guild Points, aviso nativo, aviso privado web y relaciones de alianza/rivalidad.
- Directorio: búsqueda literal por nombre, paginación, presentación, cupos y modo de ingreso. Ingreso libre si no existe una configuración del master.
- Admisión libre, con aprobación o sólo invitación. El modo sólo invitación cancela las solicitudes pendientes.
- Solicitudes de ingreso e invitaciones a personajes existentes, aceptación, rechazo, cancelación y vencimiento. El ingreso requiere que el personaje siga perteneciendo a la cuenta original y no tenga otra guild.
- Master: descripción pública, aviso privado, reclutamiento, invitaciones, aprobación, expulsión, Assistant Master (64), Battle Master (32) y miembro (0). No se puede editar ni expulsar al master.
- Salida voluntaria de miembros. El master debe gestionar disolución/traspaso en el juego.
- Chat web persistente y privado, páginas de 30 mensajes, actualización manual, máximo 500 caracteres, intervalo por cuenta, eliminación propia y moderación del master. Los mensajes no se sincronizan con el chat del cliente MU.
- Últimas 30 operaciones web visibles para el master. Las operaciones directas del juego no forman parte de este historial.
- CSRF, consultas parametrizadas, texto escapado, transacciones, rollback, control de propiedad y permisos también en el backend.

La disolución, transferencia del liderazgo, edición posterior del emblema, alianzas, rivalidades, guerras y Castle Siege se realizan en el juego. Requieren coordinar estado y reglas del servidor; el módulo muestra los datos existentes sin intentar simular sus protocolos.

## Configuración

[guilds.json](../../includes/config/guilds.json):

| Opción | Valor inicial | Uso |
| --- | --- | --- |
| `active` | `true` | Disponibilidad del módulo |
| `native_writes_enabled` | `true` | Creación y modificaciones a miembros/rangos del juego; ver requisitos anteriores |
| `dataserver_restart_required` | `true` | Informa que los cambios nativos aparecerán en el juego después de reiniciar DataServer |
| `creation_enabled` | `true` | Permitir fundar una guild desde el UserCP |
| `recruitment_enabled` | `true` | Permitir ingresos, solicitudes, invitaciones y aceptación de pendientes desde la web |
| `min_create_level` | `100` | Nivel mínimo del fundador |
| `max_members` | `40` | Límite web, incluyendo al master; ajustar al límite efectivo de tus files |
| `min_join_level` | `1` | Nivel mínimo para ingresar o solicitar ingreso |
| `max_battle_masters` | `3` | Máximo de Battle Masters |
| `request_days` | `7` | Duración de nuevas solicitudes/invitaciones |
| `chat_cooldown_seconds` | `10` | Intervalo mínimo entre mensajes de una misma cuenta |

Desde **AdminCP → Guilds** (o **Modules → Additional module tools → Guild panel**), el propietario puede activar o desactivar por separado la creación de guilds y el ingreso/invitaciones en la web. Los dos controles conservan el resto de la configuración y se aplican al guardar. Desactivar el reclutamiento también impide aceptar pendientes existentes; éstos se conservan y pueden rechazarse o cancelarse. El chat, los avisos y la consulta de guilds siguen disponibles. Estos controles no cambian las funciones dentro del juego. Las instalaciones anteriores sin `recruitment_enabled` conservan el reclutamiento habilitado.

El límite nativo puede depender del nivel o clase del master según los files. Configurar un límite web conservador que no exceda el permitido por el GameServer. No se cobra Zen desde la web.

## Compatibilidad y datos

Implementado para el esquema **XTeam de esta instalación**, inspeccionado en MSSQL: `Guild.Number`, `G_Count`, `MemberCount`, `GuildPoint`, `G_Rival`, `G_Union`, `GuildMember.G_Status` y `Character.ResetCount`. No se anuncia como adaptador universal para todas las temporadas. Los campos opcionales de otros files deben adaptarse antes de usarlo.

La identidad de la guild es `Guild.Number`, no sólo el nombre; no reseedear/reutilizar este identificador. La política web y los pendientes también se vinculan al nombre del master. Al cambiar de master dentro del juego, la configuración anterior deja de aplicarse y los pendientes anteriores caducan. La nueva admisión vuelve a libre hasta que el nuevo master la configure.

Cuando un personaje cambia de cuenta, sus pendientes anteriores dejan de ser válidos. Los mensajes conservan la autoría original. Al salir de una guild se pierde inmediatamente el acceso web a su chat; el historial sigue visible para los miembros actuales, incluidos los nuevos ingresos.

Fechas almacenadas/mostradas en UTC. La expiración es efectiva en las consultas aunque el estado histórico se actualiza al siguiente comando. Las tablas web no tienen claves foráneas a tablas nativas, para no impedir eliminaciones realizadas por el juego. Respaldarlas junto con la base y definir una retención periódica para chat/auditoría según el volumen. El borrado de mensajes es lógico.

Si `SQL_USE_2_DB` está habilitado, el usuario SQL necesita consultar y bloquear `MEMB_STAT` en la base secundaria del mismo servidor. Un estado ausente o desconocido impide escrituras nativas.

## Archivos y validación

### Idiomas y navegación

El panel y el perfil público de guild utilizan el idioma que WebEngine carga para el visitante (incluido su selector de idioma). Los catálogos están en [inglés](../../includes/languages/en/guilds.php), [español](../../includes/languages/es/guilds.php) y [portugués](../../includes/languages/pt/guilds.php). Para los demás idiomas se utiliza inglés como respaldo. Los mensajes, nombres y descripciones escritos por los jugadores no se traducen.

El selector de personaje aplica el cambio al elegirlo. Con JavaScript, las pestañas, búsquedas y formularios actualizan sólo el módulo mediante `fetch`, preservando el scroll y los controles de seguridad del servidor. Atrás/Adelante actualiza el panel; los enlaces a perfiles siguen una navegación normal. Sin JavaScript se conserva el envío tradicional y se muestra el botón de selección. Un POST con fallo de red nunca se reintenta automáticamente para evitar repetir una operación ya confirmada por el servidor.

En Buscar guild, el nombre enlaza a `/profile/guild/req/NOMBRE/`. El perfil también traduce filtros, búsqueda, contadores dinámicos y mensajes vacíos.

Pruebas adicionales: `php dev/tests/guilds-language.php` verifica catálogos y perfiles; `node dev/tests/guilds-ui.js` verifica interacciones y conservación de scroll con un entorno DOM simulado (no sustituye una revisión visual en navegador).

- [Servicio](../../includes/classes/class.guilds.php)
- [Módulo del UserCP](../../modules/usercp/guilds.php)
- [Estilos](../../templates/97d/css/guilds.css)
- [Pruebas](../tests/guilds.php)

Ejecutar `C:\xampp\php\php.exe dev\tests\guilds.php` para validaciones locales. `--integration` ejecuta pruebas SQL en una base temporal aislada, creada con un nombre aleatorio `WebEngineGuildTest_...`, y la elimina al finalizar. Requiere permisos para crear bases de prueba; no utiliza personajes ni guilds reales.
