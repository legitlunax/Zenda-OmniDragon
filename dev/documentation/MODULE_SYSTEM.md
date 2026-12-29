# Module system

Retain the Kernel/Container, lazy service factories, namespace autoloader and explicit legacy class map. Public/account modules stay in `modules/`; admin modules stay in `admincp/modules/`; versioned APIs register through the existing module registry. Services/repositories live in existing focused domain folders. Migrated account workflows and public prepared views retain their boundaries; remaining mixed legacy modules are not rewritten as part of commercial packaging.

New code should parse/security-check requests in the existing adapter, coordinate domain operations in a service, keep persistence on the operation's owning connection, and render prepared escaped data. Preserve UI markup, session/CSRF/ownership guards, response bodies and transaction/retry rules.

Only files explicitly present in the frozen distribution manifest are packaged. Unmanifested plugins/extensions/providers are excluded, even if installed. This installation's plugin directory must be inventoried before distributing a new plugin; do not automatically copy executable third-party extensions.
