<?php
if (!isset($newsWorkspaceAction) || $newsWorkspaceAction !== 'library') return;
/**
 * WebEngine CMS
 * https://webenginecms.org/
 * 
 * @version 1.2.2
 * @author Lautaro Angelico <http://lautaroangelico.com/>
 * @copyright (c) 2013-2020 Lautaro Angelico, All Rights Reserved
 * 
 * Licensed under the MIT license
 * http://opensource.org/licenses/MIT
 */
?>
<?php admin_news_heading('News library', 'Manage the announcements your community sees.', 'managenews'); ?>

<?php
$News = new News();

if($News->isNewsDirWritable()) {

	# News detele
	if(isset($_POST['delete'])) {
		admincp_require_post(true);
		$newsDeleteId=filter_var($_POST['delete'],FILTER_VALIDATE_INT,['options'=>['min_range'=>1,'max_range'=>2147483647]]);
		if($newsDeleteId===false)throw new Exception('Select a valid news article.');
		$deleteNews = $News->removeNews($newsDeleteId);
		$News->cacheNews();
		$News->updateNewsCacheIndex();
		if($deleteNews) {
			redirect(1, 'admincp/?module=managenews');
		} else {
			message('error','Invalid news ID');
		}
	}
	
	# News translation delete
	if(isset($_POST['deletetranslation'],$_POST['language'])) {
		try {
			admincp_require_post(true);
			$translationId=filter_var($_POST['deletetranslation'],FILTER_VALIDATE_INT,['options'=>['min_range'=>1,'max_range'=>2147483647]]);
			if($translationId===false||!is_string($_POST['language'])||!in_array($_POST['language'],getInstalledLanguagesList()?:[],true))throw new Exception('Select a valid news translation.');
			$News->setId($translationId);
			$News->setLanguage($_POST['language']);
			$News->deleteNewsTranslation();
			$News->updateNewsCacheIndex();
			redirect(1, 'admincp/?module=managenews');
		} catch(Exception $ex) {
			message('error', $ex->getMessage());
		}
	}
	
	# News cache
	if(($_POST['cache']??null)==='1') {
		admincp_require_post();
		$cacheNews = $News->cacheNews();
		$News->updateNewsCacheIndex();
		if($cacheNews) {
			message('success','News successfully cached');
		} else {
			message('error','There are no news to cache.');
		}
	}
	
	$news_list = $News->retrieveNews();
    $news_list = is_array($news_list) ? $news_list : [];
    ?>
    <div class="news-library-toolbar">
        <div class="news-library-count"><strong><?php echo number_format(count($news_list)); ?></strong> published articles</div>
        <div class="news-library-tools"><label class="news-search"><i class="fas fa-search" aria-hidden="true"></i><input type="search" id="news-library-search" placeholder="Find an article or author" aria-label="Search news articles" autocomplete="off"></label><?php if(!function_exists('admincp_allowed') || admincp_allowed('addnews')): ?><a class="btn btn-primary" href="<?php echo admincp_e(admin_news_url('addnews')); ?>"><i class="fas fa-plus" aria-hidden="true"></i> Publish news</a><?php endif; ?></div>
    </div>
    <div class="news-library-list">
    <?php foreach($news_list as $row):
        $News->setId($row['news_id']);
        $translations = $News->getNewsTranslationsDataList();
        $translations = is_array($translations) ? $translations : [];
    ?>
        <article class="news-article" data-news-article>
            <div class="news-article-main">
                <span class="news-article-icon"><i class="far fa-file-alt" aria-hidden="true"></i></span>
                <div class="news-article-copy"><div class="news-article-kicker"><span>Published</span><small>#<?php echo (int)$row['news_id']; ?></small></div>
                    <h2><a href="<?php echo admincp_e(__BASE_URL__.'news/'.(int)$row['news_id'].'/'); ?>" target="_blank" rel="noopener noreferrer"><?php echo admincp_e($row['news_title']); ?><i class="fas fa-external-link-alt" aria-hidden="true"></i></a></h2>
                    <div class="news-article-meta"><span><i class="far fa-user" aria-hidden="true"></i> <?php echo admincp_e($row['news_author']); ?></span><time datetime="<?php echo admincp_e(date('c',(int)$row['news_date'])); ?>"><i class="far fa-calendar-alt" aria-hidden="true"></i> <?php echo admincp_e(date('d M Y · H:i',(int)$row['news_date'])); ?></time><span><?php echo count($translations); ?> translations</span></div>
                </div>
                <div class="news-article-actions">
                    <?php if(!function_exists('admincp_allowed') || admincp_allowed('editnews')): ?><a class="btn news-edit-button" href="<?php echo admincp_e(admin_news_url('editnews',['id'=>(int)$row['news_id']])); ?>"><i class="far fa-edit" aria-hidden="true"></i> Edit article</a><?php endif; ?>
                    <?php if(!function_exists('admincp_allowed') || admincp_allowed('addnewstranslation')): ?><a class="news-translate-link" href="<?php echo admincp_e(admin_news_url('addnewstranslation',['id'=>(int)$row['news_id']])); ?>"><i class="fas fa-language" aria-hidden="true"></i> Add translation</a><?php endif; ?>
                </div>
            </div>
            <div class="news-article-footer">
                <details class="news-translations"><summary>Translations <span><?php echo count($translations); ?></span></summary>
                    <?php if(!$translations): ?><p class="news-translation-empty">No translations yet. Add a language to reach more players.</p><?php endif; ?>
                    <?php foreach($translations as $translation): ?>
                    <div class="news-translation-row"><span class="news-language"><?php echo admincp_e($translation['news_language']); ?></span><span class="news-translation-title"><?php echo admincp_e(base64_decode($translation['news_title'])); ?></span>
                        <?php if(!function_exists('admincp_allowed') || admincp_allowed('editnewstranslation')): ?><a class="news-translation-edit" href="<?php echo admincp_e(admin_news_url('editnewstranslation',['id'=>(int)$translation['news_id'],'language'=>$translation['news_language']])); ?>">Edit</a><?php endif; ?>
                        <details class="news-delete"><summary>Delete</summary><?php echo admincp_action_form('managenews',['deletetranslation'=>(int)$translation['news_id'],'language'=>$translation['news_language']],'Delete translation','btn btn-danger btn-xs','Delete this translation'); ?></details>
                    </div>
                    <?php endforeach; ?>
                </details>
                <details class="news-delete news-delete-article"><summary><i class="far fa-trash-alt" aria-hidden="true"></i> Delete article</summary><?php echo admincp_action_form('managenews',['delete'=>(int)$row['news_id']],'Delete article','btn btn-danger btn-xs','Delete this news article'); ?></details>
            </div>
        </article>
    <?php endforeach; ?>
    </div>
    <?php if(!$news_list): ?><div class="news-empty"><i class="far fa-newspaper" aria-hidden="true"></i><h2>Your news library starts here</h2><p>Publish your first announcement to keep your community up to date.</p></div><?php endif; ?>
    <p id="news-search-empty" class="news-search-empty" role="status" hidden>No articles match your search.</p>
    <footer class="news-cache-panel"><div><i class="fas fa-sync-alt" aria-hidden="true"></i><span><b>News cache</b><small>Rebuild cached articles after content or configuration changes.</small></span></div><?php echo admincp_action_form('managenews',['cache'=>'1'],'Update news cache','btn news-edit-button'); ?></footer>
    <?php
} else {
    message('error','The news cache folder is not writable.');
}
?>
</section>