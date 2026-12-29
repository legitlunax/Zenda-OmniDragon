<?php
require_once dirname(__DIR__).'/includes/backend/src/Localization/Catalog.php';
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

try {
	
	// Module status
	if(!mconfig('active')) throw new Exception(lang('error_47',true));
	
	// News object
	$News = new News();
	$cachedNews = loadCache('news.cache');
	if(!is_array($cachedNews)) throw new Exception(lang('error_61'));
	
	// Set news language
	if(config('language_switch_active',true)) {
		if(is_string($_SESSION['language_display']??null)&&check_value($_SESSION['language_display'])) {
			$News->setLanguage($_SESSION['language_display']);
		}
	}
	
	// Single news
	$requestedNewsId = $_GET['subpage']??null;$showSingleNews=false;
	if(check_value($requestedNewsId)&&(!is_scalar($requestedNewsId)||!ctype_digit((string)$requestedNewsId)||!$News->newsIdExists($requestedNewsId))){http_response_code(404);header('X-Robots-Tag: noindex, follow');echo '<h1>News article not found</h1>';return;}
	if(is_scalar($requestedNewsId)&&check_value($requestedNewsId) && $News->newsIdExists($requestedNewsId)) {
		$showSingleNews = true;
		$newsID = $requestedNewsId;
	}
	
	// News list
	$newsCopy = \WebEngine\Backend\Localization\Catalog::runtime()->group('news');
	$newsEscape=static function($value){return htmlspecialchars((string)$value,ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8');};
	$newsLimit=max(1,(int)mconfig('news_list_limit'));
	if(!$showSingleNews)echo '<section class="mu-news-list"><header class="mu-news-list-heading"><h1>'.$newsEscape($newsCopy['title']).'</h1><span>'.min(count($cachedNews),$newsLimit).'</span></header><div class="mu-news-list-items">';
	else echo '<a class="mu-news-back" href="'.$newsEscape(__BASE_URL__.'news/').'"><i class="fa-solid fa-arrow-left" aria-hidden="true"></i>'.$newsEscape($newsCopy['back']).'</a>';
	$i = 0;
	foreach($cachedNews as $newsArticle) {
		if($showSingleNews) if($newsArticle['news_id'] != $newsID) continue;
		$News->setId($newsArticle['news_id']);
		
		if(!$showSingleNews&&$i >= $newsLimit) break;
		
		$news_id = (int)$newsArticle['news_id'];
		$news_title = base64_decode($newsArticle['news_title']);
		$news_author = $newsArticle['news_author'];
		$news_date = $newsArticle['news_date'];
		$news_url = __BASE_URL__.'news/'.$news_id.'/';
		
		// translated news title
		if(config('language_switch_active',true)) {
			if(is_string($_SESSION['language_display']??null)&&check_value($_SESSION['language_display']) && is_array($newsArticle['translations']??null)) {
				if(array_key_exists($_SESSION['language_display'], $newsArticle['translations'])) {
					$news_title = base64_decode($newsArticle['translations'][$_SESSION['language_display']]);
				}
			}
		}
		
		if(!$showSingleNews){
			$preview=\WebEngine\Backend\Security\NewsContent::sanitize((string)$News->LoadCachedNews());
			$preview=preg_replace('~<style\b[^>]*>.*?</style>~is','',$preview);
			$preview=preg_replace('~</(?:p|div|h[1-6]|li|tr|blockquote)>|<br\s*/?>~i',' ',$preview);
			$preview=trim(preg_replace('/\s+/u',' ',html_entity_decode(strip_tags($preview),ENT_QUOTES|ENT_HTML5,'UTF-8')));
			$preview=mb_strimwidth($preview,0,180,'…','UTF-8');
			echo '<article class="mu-news-row"><time class="mu-news-date" datetime="'.date('c',(int)$news_date).'"><strong>'.date('d',(int)$news_date).'</strong><span>'.date('M',(int)$news_date).'</span></time><div class="mu-news-row-body">';
			echo '<div class="mu-news-row-meta"><span>'.$newsEscape($news_author).'</span><time datetime="'.date('c',(int)$news_date).'">'.date('d M Y',(int)$news_date).'</time>'.($i===0?'<span class="mu-news-latest">'.$newsEscape($newsCopy['latest']).'</span>':'').'</div>';
			echo '<h3><a href="'.$newsEscape($news_url).'">'.$newsEscape($news_title).'</a></h3>';
			if($preview!=='')echo '<p>'.$newsEscape($preview).'</p>';
			echo '</div><a class="mu-news-open" href="'.$newsEscape($news_url).'" aria-label="'.$newsEscape($newsCopy['read'].': '.$news_title).'"><i class="fa-solid fa-arrow-right" aria-hidden="true"></i></a></article>';
			$i++;continue;
		}
		if(mconfig('news_short')) {
			if($showSingleNews) {
				$loadNewsCache = $News->LoadCachedNews();
			} else {
				$loadNewsCache = $News->LoadCachedNews(true);
				$loadNewsCache .= '<a href="'.$news_url.'" class="news-readmore">' . lang('news_txt_3') . '</a>';
			}
		} else {
			$loadNewsCache = $News->LoadCachedNews();
		}
		$loadNewsCache=\WebEngine\Backend\Security\NewsContent::sanitize((string)$loadNewsCache);
		// An article keeps its pictures addressed from the site root, so the
		// article survives a change of address. A browser reads a relative
		// address against the page it is on, and an article is served from
		// /news/33/, so the pictures are addressed before they are rendered.
		$loadNewsCache=(new \WebEngine\Backend\PublicSite\ArticleImages(__BASE_URL__))->resolve($loadNewsCache);
		
		echo '<div class="panel panel-news mu-news-article">';
			echo '<div class="panel-heading">';
				echo '<h3 class="panel-title"><a href="'.htmlspecialchars($news_url,ENT_QUOTES | ENT_SUBSTITUTE,'UTF-8').'">'.htmlspecialchars((string)$news_title,ENT_QUOTES | ENT_SUBSTITUTE,'UTF-8').'</a></h3>';
			echo '</div>';
			if($showSingleNews||mconfig('news_expanded') > $i) {
				echo '<div class="panel-body news-content">';
					echo $loadNewsCache;
				echo '</div>';
				echo '<div class="panel-footer">';
					echo '<div class="col-xs-6 nopadding">';
						echo '<span class="news-author"><i class="fa-solid fa-user"></i> '.htmlspecialchars((string)$news_author).'</span>';
					echo '</div>';
					echo '<div class="col-xs-6 nopadding text-right">';
						echo date("l, F jS Y",$news_date);
					echo '</div>';
				echo '</div>';
			}
		echo '</div>';
		
		$i++;
	}
	if(!$showSingleNews)echo '</div></section>';

} catch(Exception $ex) {
	message('warning', $ex->getMessage());
}
