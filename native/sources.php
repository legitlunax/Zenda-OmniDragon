<?php
declare(strict_types=1);
/** Reviewed dependency boundary for the bounded native delivery and its package checks. */
$backend = [
    'Account/LoginRepository.php', 'Account/SqlLoginRepository.php', 'Account/CredentialQueries.php',
    'Account/LoginCredentials.php', 'Account/LoginException.php', 'Account/SqlLoginAttempts.php',
    'Game/PasswordCodec.php', 'Game/KayitoAccountIdentity.php', 'Config/FileUpdate.php', 'Config/Repository.php',
    'Support/SafePath.php', 'Support/Logger.php', 'Support/RequestContext.php',
    'Http/Request.php', 'Http/Response.php', 'Http/Router.php', 'Http/Exception.php',
    'Security/Session.php', 'Security/SessionIdentity.php', 'Security/AdminPolicy.php', 'Security/AdminRequest.php',
    'Security/AdminElevation.php', 'Security/RateLimiter.php',
    'Omniversal/DownloadSettings.php', 'Omniversal/DownloadSettingsInterface.php',
    'Modules/DownloadSettingsRoutes.php', 'Modules/LoginRoutes.php', 'Native/Application.php',
    'Account/LoginSqlGateway.php', 'Native/DraftLoginProvider.php',
    'Account/RecoveryRepository.php', 'Account/AtomicRecoveryRepository.php', 'Account/RecoveryException.php',
    'Account/RecoveryFlow.php', 'Account/WorkflowMailer.php', 'Modules/RecoveryRoutes.php',
    'Account/SqlRecoveryRepository.php',
    'Native/DraftRecoveryProvider.php',
    'Game/AutoDraftRuntime.php', 'Game/PublishedAuthority.php',
    'Omniversal/Items/ItemCodecCatalog.php',
    'Database/Universal/Commerce/Contracts/SqlConnectionInterface.php',
    'Database/Universal/Commerce/PdoMssqlConnection.php', 'Database/Universal/Commerce/NativeSqlsrvConnection.php',
    'Database/Universal/Commerce/ParameterBindings.php', 'Database/Universal/Commerce/Persistence/DatabaseOperationException.php',
];
$sources=[];
foreach ($backend as $file) $sources['WebEngine\\Backend\\'.str_replace('/', '\\', substr($file,0,-4))]='includes/backend/src/'.$file;
// Exact canonical dependencies only; no general commerce package or legacy class map.
$sources['ZendaMod\\CommerceCore\\Domain\\Items\\ItemCodecCatalog']='includes/commerce-core/Domain/Items/ItemCodecCatalog.php';
$sources['WebEngine\\Backend\\Commerce\\Domain\\Items\\ItemCodecCatalog']='includes/backend/src/Commerce/Domain/Items/ItemCodecCatalog.php';
$sources['ZendaMod\\CommerceCore\\Persistence\\DatabaseOperationException']='includes/commerce-core/Persistence/DatabaseOperationException.php';
return $sources;
