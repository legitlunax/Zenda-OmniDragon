<?php
/** Shared presentation only: WorkspaceCatalog and host authorization own the links. */
if (!defined('access') || access !== 'admincp') { http_response_code(404); exit; }
$adminDirectoryCatalog = new \WebEngine\Backend\ControlCenter\WorkspaceCatalog(__PATH_ADMINCP_MODULES__);
$adminDirectoryGroups = $adminDirectoryCatalog->navigation((array)config('admins',true),(string)($_SESSION['username'] ?? ''));
?>
<details class="od-admin-directory" id="admin-workspace-directory">
    <summary><span>Explore administration</span><small>WORKSPACES / EXISTING EDITORS</small></summary>
    <div class="od-admin-directory-body">
        <label for="admin-workspace-search" id="admin-workspace-search-label" hidden>Find an administration page</label>
        <input id="admin-workspace-search" type="search" class="form-control" maxlength="120" placeholder="Search permitted pages…" autocomplete="off" hidden>
        <p class="od-admin-directory-note">Only installed, permitted destinations are listed. Each editor retains its authorization and save behavior.</p>
        <p id="admin-workspace-empty" role="status" hidden>No permitted pages match this search.</p>
        <div class="od-admin-directory-grid">
        <?php foreach ($adminDirectoryGroups as $adminDirectoryGroup): ?>
            <section id="admin-workspace-<?php echo admincp_e($adminDirectoryGroup['id']); ?>" data-admin-workspace tabindex="-1">
                <h2><?php echo admincp_e($adminDirectoryGroup['label']); ?></h2>
                <ul>
                <?php foreach ($adminDirectoryGroup['pages'] as $adminDirectoryPage):
                    // The old landing remains bookmarked-compatible, not a second navigation tab.
                    if ($adminDirectoryPage['module'] === 'control_center') continue;
                    $adminDirectoryQuery = http_build_query($adminDirectoryPage['query'],'','&',PHP_QUERY_RFC3986);
                    $adminDirectoryRoute = $adminDirectoryPage['module'].($adminDirectoryQuery!==''?'&'.$adminDirectoryQuery:''); ?>
                    <li data-admin-page><a href="<?php echo admincp_e(admincp_base($adminDirectoryRoute)); ?>"><?php echo admincp_e($adminDirectoryPage['label']); ?></a></li>
                <?php endforeach; ?>
                </ul>
            </section>
        <?php endforeach; ?>
        </div>
    </div>
</details>