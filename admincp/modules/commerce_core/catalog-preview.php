<?php
/**
 * The read-only catalogue preview, as JSON.
 *
 * The Products & Packages editor asks what an unsaved draft would look like
 * while an operator is still typing. This answers that question and nothing
 * else: it reads the draft with the rules the save uses, renders it with the
 * tooltip service the player sees, and writes no record, allocates no serial,
 * moves no inventory and charges nobody.
 *
 * The endpoint is a reader. The administration guard in the module that
 * includes this file has already proved the caller is an elevated
 * administrator and that the request carries this page's security token.
 *
 * @var \WebEngine\Backend\Commerce\Admin\GlobalCatalogWorkspace $catalogWorkspace
 * @var array<string,mixed> $catalogPreviewInput
 */
return json_encode(
    ['ok' => true, 'preview' => $catalogWorkspace->previewDraft($catalogPreviewInput)],
    JSON_UNESCAPED_SLASHES
);

