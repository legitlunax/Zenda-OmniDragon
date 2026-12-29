# Commercial installation

1. Back up the intended website/configuration/database before installing or updating.
2. Extract the ZIP into its own folder inside htdocs. Retain license.lic, includes/backend/vendor, clean configuration, empty cache/log slots, the plugins directory and included Apache rules. New YAK Pro packages need no PHPBolt/Sodium extension, YAK Pro/PHP-Parser installation, Composer download, php.ini change or Apache runtime reconfiguration.
3. Use PHP compatible with the declared target (7.4 in this build), the existing CMS extensions and the SQL Server driver appropriate to your selected connection. The ZIP includes PHP library dependencies; it does not replace XAMPP or SQL Server. See XAMPP_DEPENDENCIES.md.
4. Confirm private includes/config/dev/documentation paths and license.lic are HTTP-denied before adding real configuration. Run the standalone CLI checker if needed; it never boots the CMS or SQL.
5. Open /install/ under exactly the signed domain and upload the package's license.lic. This existing verified license authorizes setup/recovery without a second key. Configure your own SQL, administrator, SMTP and providers. Protected CLI commands require WEBSITE_LICENSE_HOST=<signed-domain>.
6. Validate application behavior with synthetic accounts and a designated non-production database before public deployment. Provider webhooks/signatures/environments remain independent checks.

For local previews, the owner can issue/reissue localhost or a valid local hostname and generate a new build. The browser URL may include a port and installation folder; the signed license contains only the hostname. WWW is an explicit alias. Missing/modified licenses or a wrong hostname return a generic 403. Keep the bundled PHP verifier libraries intact.

Earlier PHPBolt packages still need their old loader or regeneration. Existing installed XAMPP settings are not rewritten by this migration. See YAKPRO.md for the new protection workflow.
