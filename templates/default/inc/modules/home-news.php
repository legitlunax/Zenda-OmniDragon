<?php
if (!defined('access')) exit;
require_once dirname(__DIR__, 4).'/includes/backend/src/PublicSite/Copy.php';
$homeNewsCopy=\WebEngine\Backend\PublicSite\Copy::get('home-news',$homeLocale);
?>
<article class="gb-home-card gb-news-card">
    <header><h2><i class="fa-regular fa-newspaper" aria-hidden="true"></i><?php echo $he($ht['news']); ?></h2><a href="<?php echo __BASE_URL__; ?>news/"><?php echo $he($ht['all_news']); ?> <i class="fa-solid fa-arrow-right" aria-hidden="true"></i></a></header>
    <div class="gb-news-stories">
        <?php if(!$homeNews): ?><p class="gb-empty"><?php echo $he($ht['empty']); ?></p><?php endif; ?>
        <?php foreach($homeNews as $index=>$article): $title=base64_decode($article['news_title']); $date=(int)$article['news_date']; ?>
        <a class="gb-news-story<?php echo $index===0?' is-latest':''; ?>" href="<?php echo __BASE_URL__.'news/'.(int)$article['news_id'].'/'; ?>">
            <span class="gb-news-thumbnail"><img src="<?php echo $he($article['thumbnail']); ?>" width="240" height="160" alt="" loading="lazy" decoding="async"><i class="fa-regular fa-newspaper" aria-hidden="true"></i></span>
            <span class="gb-news-story-body">
                <?php if($index===0): ?><span class="gb-news-latest-label"><?php echo $he($homeNewsCopy['latest']); ?></span><?php endif; ?>
                <strong class="gb-news-story-title"><?php echo $he($title); ?></strong>
                <span class="gb-news-story-meta"><time datetime="<?php echo date('c',$date); ?>"><i class="fa-regular fa-calendar" aria-hidden="true"></i><?php echo date('d M Y',$date); ?></time><span><?php echo $he($article['news_author']); ?></span></span>
                <?php if($index===0): ?><span class="gb-news-read"><?php echo $he($homeNewsCopy['read']); ?><i class="fa-solid fa-arrow-right" aria-hidden="true"></i></span><?php endif; ?>
            </span>
            <?php if($index>0): ?><i class="fa-solid fa-chevron-right gb-news-story-arrow" aria-hidden="true"></i><?php endif; ?>
        </a>
        <?php endforeach; ?>
    </div>
</article>
