# Character module

The unified UserCP module is available at `/usercp/character/`. It replaces the separate Add Stats, Reset, Grand Reset, Clear PK and Unstick menu entries, and adds Change Name and Change Class.

## Installation

The additive request-log table is defined in [7 - WEBENGINE CHARACTER.sql](./7%20-%20WEBENGINE%20CHARACTER.sql). It can be installed with:

`C:\xampp\php\php.exe sql\install-character.php`

The installer is safe to run again. Existing character data is not changed.

## Configuration

Open **AdminCP → Personajes → Modulo de Personajes**. Every action can be enabled separately and can have a Zen or WebEngine credit cost. Existing Reset and Grand Reset level, reset, Zen, stat and point rules were imported. Their former WebEngine credit reward IDs do not exist in this database, so credit rewards start disabled; configure a valid credit configuration ID before enabling a reward.

Change Name and Change Class are free initially. Their costs can be changed in AdminCP.

Change Class requires the whole account to be disconnected. All normal equipment, extra equipment and visual equipment slots must be empty. It returns allocated stats as free points, applies the target class base stats, and clears skills, class quests and master progression. Inventory contents outside equipment slots are preserved.

The initial class list reflects classes currently present on this server: Dark Wizard, Dark Knight, Fairy Elf and Magic Gladiator. Add other base class IDs in AdminCP only after the corresponding class is enabled in the game server.

Change Name checks the Character table case-insensitively and updates character slots, guild records, friend references, rankings, events, offline systems, WebEngine guild requests/chat, and other detected XTeam character-name tables in one transaction.

## Verification

Run static checks with:

`C:\xampp\php\php.exe dev\tests\character-panel.php`

Run full isolated SQL tests with:

`C:\xampp\php\php.exe dev\tests\character-panel-sql.php`

The SQL tests create and remove a disposable database; production accounts are never modified.
