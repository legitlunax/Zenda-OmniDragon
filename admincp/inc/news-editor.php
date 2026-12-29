<?php
/** Shared article/translation editor. Persistence remains owned by News.
 * Based on WebEngine CMS 1.3.0, Lautaro Angelico, copyright 2013-2019, MIT.
 */
if(!isset($newsWorkspaceAction)||!in_array($newsWorkspaceAction,['create','edit','translate','edit-translation'],true))return;
$translation=in_array($newsWorkspaceAction,['translate','edit-translation'],true);
$editing=in_array($newsWorkspaceAction,['edit','edit-translation'],true);
$titles=['create'=>'Publish news','edit'=>'Edit article','translate'=>'Add translation','edit-translation'=>'Edit translation'];
$policy=admin_news_actions()[$newsWorkspaceAction];
admin_news_heading($titles[$newsWorkspaceAction],$translation?'Bring your announcement to another language.':'Share announcements, events and updates with your community.',$policy);
echo '<div class="card news-editor-panel"><div class="card-body">';
try {
    $News=new News();loadModuleConfigs('news');
    if(!$News->isNewsDirWritable())throw new Exception('The news cache folder is not writable.');
    $newsId=$_GET['id']??null;$language='';$languagesList=[];$newsData=[];
    if($newsWorkspaceAction!=='create') {
        if(!is_scalar($newsId)||filter_var($newsId,FILTER_VALIDATE_INT,['options'=>['min_range'=>1]])===false)throw new Exception('Select a valid news article.');
        if($newsWorkspaceAction==='edit-translation') {
            $language=$_GET['language']??null;
            if(!is_string($language)||!in_array($language,getInstalledLanguagesList()?:[],true))throw new Exception('Select a valid article and installed language.');
            $News->setId($newsId);$News->setLanguage($language);$newsData=$News->loadNewsTranslationData();
            if(is_array($newsData)) {
                $newsData['news_title']=base64_decode($newsData['news_title']);
                $newsData['news_content']=base64_decode($newsData['news_content']);
            }
        } else $newsData=$News->loadNewsData($newsId);
        if(!is_array($newsData)||!$newsData)throw new Exception('Could not load news data.');
    }
    if($newsWorkspaceAction==='translate') {
        $languagesList=getInstalledLanguagesList();
        if(!is_array($languagesList))throw new Exception('There are no available languages.');
        $languagesList=array_values(array_filter($languagesList,static function($installed){return $installed!==config('language_default',true);}));
        $language=is_string($_POST['news_language']??null)?$_POST['news_language']:'';
    }
    $newsTitle=is_string($_POST['news_title']??null)?($translation?$_POST['news_title']:trim($_POST['news_title'])):($newsData['news_title']??'');
    $newsContent=is_string($_POST['news_content']??null)?$_POST['news_content']:($newsData['news_content']??'');
    $newsAuthor=is_string($_POST['news_author']??null)?trim($_POST['news_author']):($newsData['news_author']??'Administrator');
    $newsDate=is_string($_POST['news_date']??null)?trim($_POST['news_date']):date('Y-m-d H:i',(int)($newsData['news_date']??time()));
    // The cover picture of the article: the one the news overview shows for it.
    $newsTemplate=(string)(defined('TEMPLATE_NAME')?TEMPLATE_NAME:(string)config('website_template',true));
    $newsImages=new \WebEngine\Backend\PublicSite\NewsImages(
        (defined('__PATH_TEMPLATE_ROOT__')?__PATH_TEMPLATE_ROOT__:'').'img/news',
        (defined('__PATH_TEMPLATE_IMG__')?__PATH_TEMPLATE_IMG__:'').'news/',
        'templates/'.$newsTemplate.'/img/news/'
    );
    $newsCover=\WebEngine\Backend\Security\NewsContent::coverOf($newsContent);
    if(isset($_POST['news_submit'])) {
        admincp_require_post();
        $fields=$translation?['news_title','news_content']:['news_title','news_author','news_content'];
        if($newsWorkspaceAction==='edit')$fields[]='news_date';
        foreach($fields as $field)if(!is_string($_POST[$field]??null))throw new Exception('Enter a title, author, HTML content and date where required.');
        if($translation) {
            if(!is_scalar($_POST['news_id']??null)||(string)$_POST['news_id']!==(string)$newsId
                ||($editing?($_POST['news_language']??null)!==$language:!in_array($language,$languagesList,true)))throw new Exception('Select a valid article and installed language.');
            $News->setId($newsId);$News->setLanguage($language);$News->setTitle($newsTitle);$News->setContent($newsContent);
            if($editing)$News->updateNewsTransation();else $News->addNewsTransation();
            $News->updateNewsCacheIndex();redirect(1,'admincp/?module=managenews');
        } elseif(!$News->checkTitle($newsTitle))message('error','The title must contain between 4 and 80 characters.');
        elseif(!$News->checkContent($newsContent))message('error','Enter at least 4 characters of HTML source code.');
        elseif(!check_value($newsAuthor))message('error','The author is required.');
        elseif($editing&&strtotime($newsDate)===false)message('error','The news date is not valid. Use the format YYYY-MM-DD HH:MM.');
        else {
            // A chosen cover replaces the one the article carried, and only a
            // picture of the template may be chosen.
            $chosenCover=is_string($_POST['news_cover']??null)?trim($_POST['news_cover']):'';
            if($chosenCover!==''&&!$newsImages->owns($chosenCover))message('error','Choose a cover image of the template.');
            else {
                $newsContent=\WebEngine\Backend\Security\NewsContent::withCover($newsContent,$chosenCover===''?'':$newsImages->path($chosenCover));
                $saved=$editing?$News->editNews($newsId,$newsTitle,$newsContent,$newsAuthor,0,$newsDate):$News->addNews($newsTitle,$newsContent,$newsAuthor,0);
                if($saved){$News->cacheNews();$News->updateNewsCacheIndex();redirect(1,'admincp/?module=managenews');}
            }
        }
    }
    $parameters=$newsWorkspaceAction==='create'?[]:['id'=>$newsId];
    if($newsWorkspaceAction==='edit-translation')$parameters['language']=$language;
    ?>
    <p class="news-source-note"><strong>HTML source mode:</strong> HTML formatting, inline CSS and article-scoped &lt;style&gt; blocks are supported. Images, links and tables are preserved. Scripts, unsafe links and interactive code are removed before publishing. Use an HTML fragment rather than a complete document.</p>
    <form class="news-editor-form<?php echo $translation?' news-translation-form':''; ?>" role="form" method="post" action="<?php echo admincp_e(admin_news_url($policy,$parameters)); ?>">
        <?php echo csrf_field(); ?>
        <?php if($translation): ?>
        <input type="hidden" name="news_id" value="<?php echo (int)$newsId; ?>">
        <?php if($editing): ?><input type="hidden" name="news_language" value="<?php echo admincp_e($language); ?>"><?php endif; ?>
        <div class="form-group news-field news-field-language"><label for="translation-language">Language</label>
            <select class="form-control" id="translation-language"<?php echo $editing?' disabled':' name="news_language" required'; ?>>
            <?php if($editing): ?><option><?php echo admincp_e($language); ?></option>
            <?php else: ?><option value="">Select a language</option>
            <?php foreach($languagesList as $installed): ?><option value="<?php echo admincp_e($installed); ?>"<?php echo $language===$installed?' selected':''; ?>><?php echo admincp_e($installed); ?></option><?php endforeach;endif; ?>
            </select>
        </div>
        <?php endif; ?>
        <div class="form-group news-field news-field-title"><label for="news_title">Article title</label><input type="text" class="form-control" id="news_title" name="news_title" minlength="4" maxlength="80" value="<?php echo admincp_e($newsTitle); ?>" required></div>
        <div class="form-group news-field news-field-content"><label for="news_content">Article content <span>HTML source</span></label><textarea class="form-control mu-admin-inline-style-009" id="news_content" name="news_content" rows="22" minlength="4" spellcheck="false" required><?php echo admincp_e($newsContent); ?></textarea></div>
        <?php if(!$translation): ?>
        <div class="form-group news-field news-field-author"><label for="news_author">Published by</label><input type="text" class="form-control" id="news_author" name="news_author" value="<?php echo admincp_e($newsAuthor); ?>" required></div>
        <div class="form-group news-field news-field-cover">
            <label>Cover image <span>News overview</span></label>
            <?php $newsCoverImages=$newsImages->available(); ?>
            <?php if(!$newsCoverImages): ?>
            <p class="news-cover-empty">This template offers no cover images yet. Add pictures to <code>templates/<?php echo admincp_e(trim((string)(defined('TEMPLATE_NAME')?TEMPLATE_NAME:'default'),'/')); ?>/img/news/</code> to choose one here.</p>
            <?php else: ?>
            <div class="news-cover-picker">
                <label class="news-cover-option"><input type="radio" name="news_cover" value=""<?php echo $newsCover===''?' checked':''; ?>><span class="news-cover-option-name">Without cover</span></label>
                <?php foreach($newsCoverImages as $newsCoverImage): ?>
                <label class="news-cover-option"><input type="radio" name="news_cover" value="<?php echo admincp_e($newsCoverImage['file']); ?>"<?php echo basename($newsCover)===$newsCoverImage['file']?' checked':''; ?>><img src="<?php echo admincp_e($newsCoverImage['url']); ?>" alt="" loading="lazy"><span class="news-cover-option-name"><?php echo admincp_e($newsCoverImage['name']); ?></span></label>
                <?php endforeach; ?>
            </div>
            <p class="news-cover-hint">The cover is the picture the home page and the news list show for this article. It never replaces a picture inside the article body.</p>
            <?php endif; ?>
        </div>
        <?php if($editing): ?><div class="form-group news-field news-field-date"><label for="news_date">Publication date</label><input type="text" class="form-control" id="news_date" name="news_date" value="<?php echo admincp_e($newsDate); ?>" required></div><?php endif;endif; ?>
        <button type="submit" class="btn btn-primary news-submit" name="news_submit" value="1"><?php echo $translation?($editing?'Update News Translation':'Add News Translation'):($editing?'Save changes':'Publish article'); ?></button>
        <a class="news-cancel" href="<?php echo admincp_e(admin_news_url('managenews')); ?>">Back to news library</a>
    </form>
    <?php
} catch(Exception $error){message('error',admincp_e($error->getMessage()));}
echo '</div></div></section>';