<?php
declare(strict_types=1);
namespace WebEngine\Backend\Omniversal;

/** News articles, translations and the article cache; the news mechanism keeps every rule. */
interface NewsContentInterface
{
    /** Whether the news cache directory accepts the published articles. */
    public function cacheWritable(): bool;
    /** Publish one article; the news mechanism owns the sanitisation, the title and body limits and the comment flag. */
    public function publish(string $title, string $content, string $author = 'Administrator', bool $comments = true): bool;
    /** Replace one published article; the news mechanism owns the sanitisation, the limits and the publication date. */
    public function edit(int $id, string $title, string $content, string $author, string $date, bool $comments = false): bool;
    /** Remove one published article with its translations; the news mechanism owns the existence proof. */
    public function remove(int $id): bool;
    /** The published articles; the news mechanism owns the order and the decoding. */
    public function articles(): array;
    /** One published article; null when the article is not published. */
    public function article(int $id): ?array;
    /** The cached body of one article in one language; the news mechanism owns the translation fallback. */
    public function body(int $id, string $language = '', bool $short = false): ?string;
    /** The translations of one published article. */
    public function translations(int $id): array;
    /** One stored translation of one article; null when the translation does not exist. */
    public function translation(int $id, string $language): ?array;
    /** Publish one translation of one article; the news mechanism owns the duplicate proof and the translation cache. */
    public function addTranslation(int $id, string $language, string $title, string $content): void;
    /** Replace one translation of one article; the news mechanism owns the translation cache. */
    public function editTranslation(int $id, string $language, string $title, string $content): void;
    /** Remove one translation of one article; the news mechanism owns the translation cache. */
    public function removeTranslation(int $id, string $language): void;
    /** Rebuild the article cache and its index; the news mechanism owns the writable check and the index content. */
    public function cache(): bool;
}
