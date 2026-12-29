<?php
declare(strict_types=1);
namespace WebEngine\Backend\Omniversal;

/**
 * Names the news mechanism's operations.
 *
 * The news class owns the content sanitisation, the title and body limits,
 * the writable-directory check, the article cache, the cache index and the
 * translation files. The gateway repeats none of them and never answers for
 * a missing news mechanism.
 */
final class NewsContent implements NewsContentInterface
{
    private ?\News $news;

    public function __construct(?\News $news = null)
    {
        $this->news = $news;
    }

    private function news(): \News
    {
        if ($this->news === null) throw new \LogicException('News mechanism is unavailable.');
        return $this->news;
    }

    /**
     * A fresh copy of the mechanism for one operation.
     *
     * The news class keeps the article and the language it is about to read
     * or to write, so one operation never inherits the article or the
     * language of another.
     */
    private function pending(): \News
    {
        return clone $this->news();
    }

    public function cacheWritable(): bool
    {
        return (bool)$this->news()->isNewsDirWritable();
    }

    public function publish(string $title, string $content, string $author = 'Administrator', bool $comments = true): bool
    {
        return (bool)$this->pending()->addNews($title, $content, $author, $comments ? 1 : 0);
    }

    public function edit(int $id, string $title, string $content, string $author, string $date, bool $comments = false): bool
    {
        return (bool)$this->pending()->editNews($id, $title, $content, $author, $comments ? 1 : 0, $date);
    }

    public function remove(int $id): bool
    {
        return (bool)$this->pending()->removeNews($id);
    }

    public function articles(): array
    {
        return (array)$this->pending()->retrieveNews();
    }

    public function article(int $id): ?array
    {
        $article = $this->pending()->loadNewsData($id);
        return is_array($article) ? $article : null;
    }

    public function body(int $id, string $language = '', bool $short = false): ?string
    {
        $news = $this->pending();
        $news->setId($id);
        $news->setLanguage($language);
        $body = $news->LoadCachedNews($short);
        return is_string($body) ? $body : null;
    }

    public function translations(int $id): array
    {
        $news = $this->pending();
        $news->setId($id);
        return (array)$news->getNewsTranslationsDataList();
    }

    public function translation(int $id, string $language): ?array
    {
        $news = $this->pending();
        $news->setId($id);
        $news->setLanguage($language);
        $translation = $news->loadNewsTranslationData();
        return is_array($translation) ? $translation : null;
    }

    public function addTranslation(int $id, string $language, string $title, string $content): void
    {
        $news = $this->pending();
        $news->setId($id);
        $news->setLanguage($language);
        $news->setTitle($title);
        $news->setContent($content);
        $news->addNewsTransation();
    }

    public function editTranslation(int $id, string $language, string $title, string $content): void
    {
        $news = $this->pending();
        $news->setId($id);
        $news->setLanguage($language);
        $news->setTitle($title);
        $news->setContent($content);
        $news->updateNewsTransation();
    }

    public function removeTranslation(int $id, string $language): void
    {
        $news = $this->pending();
        $news->setId($id);
        $news->setLanguage($language);
        $news->deleteNewsTranslation();
    }

    public function cache(): bool
    {
        $news = $this->pending();
        $cached = (bool)$news->cacheNews();
        // The index carries the translation titles the list renders; the
        // mechanism owns its content and its outcome.
        $news->updateNewsCacheIndex();
        return $cached;
    }
}
