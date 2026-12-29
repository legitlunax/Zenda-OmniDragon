<?php
/** Shared presentation for the news workspace. */
require_once __DIR__.'/actions.php';
require_once __DIR__.'/configuration.php';

/** Existing policy IDs remain authoritative; actions never become paths or grants. */
function admin_news_actions(): array
{
    return ['library'=>'managenews','create'=>'addnews','edit'=>'editnews',
        'translate'=>'addnewstranslation','edit-translation'=>'editnewstranslation','settings'=>'newssettings'];
}

function admin_news_url(string $module, array $parameters=[]): string
{
    $action=array_search($module,admin_news_actions(),true);
    if($action===false)throw new InvalidArgumentException('Unknown News operation.');
    return admincp_base('managenews'.($action==='library'?'':'&news_action='.$action)
        .($parameters?'&'.http_build_query($parameters,'','&',PHP_QUERY_RFC3986):''));
}

function admin_news_workspace(?string $forcedAction=null): void
{
    $newsWorkspaceAction=$forcedAction ?? ($_GET['news_action'] ?? 'library');
    $actions=admin_news_actions();
    if(!is_string($newsWorkspaceAction)||!isset($actions[$newsWorkspaceAction])) {
        http_response_code(400);message('error','Choose a valid News action.');return;
    }
    if(!\WebEngine\Backend\Security\AdminPolicy::allows((array)config('admins',true),
        (string)($_SESSION['username']??''),$actions[$newsWorkspaceAction],$_SERVER['REQUEST_METHOD']??'GET')) {
        http_response_code(403);message('error','Access denied.');return;
    }
    if($newsWorkspaceAction==='library')require __DIR__.'/news-library.php';
    elseif($newsWorkspaceAction==='settings') {
        admin_news_heading('News Settings','Configure news availability, display, summaries and pagination.','newssettings');
        echo '<section class="card news-editor-panel"><div class="card-body">';
        require dirname(__DIR__).'/modules/mconfig/news.php';
        echo '</div></section></section>';
    } else require __DIR__.'/news-editor.php';
}

function admin_news_heading(string $title, string $description, string $active): void
{
    if(in_array($active,['editnews','addnewstranslation','editnewstranslation'],true))$active='managenews';
    if(in_array($active,['managenews','addnews'],true)) {
        $description .= ' News supports HTML and CSS. You can ask an AI tool such as ChatGPT or Gemini to generate an announcement in HTML and CSS, then paste the generated HTML fragment into the article content field.';
    }
    echo '<section class="admin-news"><header class="news-heading"><div><span class="news-eyebrow">COMMUNITY CONTENT</span><h1>'.admincp_e($title).'</h1><p>'.admincp_e($description).'</p></div><span class="news-heading-icon"><i class="far fa-newspaper" aria-hidden="true"></i></span></header><nav class="news-tabs" aria-label="News workspace">';
    foreach(['managenews'=>'News library','addnews'=>'Publish news','newssettings'=>'News Settings'] as $module=>$label) {
        if(function_exists('admincp_allowed') && !admincp_allowed($module)) continue;
        echo '<a href="'.admincp_e(admin_news_url($module)).'"'.($active===$module?' aria-current="page"':'').'>'.admincfg_icon($module).admincp_e($label).'</a>';
    }
    echo '</nav>';
}
