<?php

namespace App\Console\Commands;

use App\Models\Post;
use Illuminate\Console\Command;

/**
 * One-off clean-up (2026-12-28): some knowledge base posts were pasted with
 * their section titles ("1. Start With the Funder", "Conclusion") as plain
 * paragraphs, so the titles read like body text and search engines see no
 * sections. This turns those paragraphs into real headings.
 *
 * Only posts with no headings at all are touched, and only paragraphs that
 * are a whole numbered title, or just "Introduction" or "Conclusion".
 * Shows what it would change unless --apply is given.
 */
class PromotePostHeadings extends Command
{
    protected $signature = 'posts:promote-headings {--apply : Save the changes (otherwise only lists them)}';

    protected $description = 'Turn section-title paragraphs into headings in knowledge base posts that have none';

    private const TITLE_PARAGRAPH = '/<p\b[^>]*>(.*?)<\/p>/is';

    public function handle(): int
    {
        $apply = (bool) $this->option('apply');
        $changedPosts = 0;

        Post::query()->orderBy('id')->each(function (Post $post) use ($apply, &$changedPosts): void {
            $html = (string) $post->content;

            if (preg_match('/<h[1-6]\b/i', $html) === 1) {
                return;
            }

            $titles = [];
            $updated = preg_replace_callback(self::TITLE_PARAGRAPH, function (array $match) use (&$titles): string {
                $text = self::plainText($match[1]);

                if (! self::isSectionTitle($text)) {
                    return $match[0];
                }

                $titles[] = $text;

                return '<h2>'.e($text).'</h2>';
            }, $html) ?? $html;

            if ($titles === []) {
                return;
            }

            $changedPosts++;
            $this->line("{$post->slug}: ".count($titles).' heading(s)');
            foreach ($titles as $title) {
                $this->line("  - {$title}");
            }

            if ($apply) {
                $post->content = $updated;
                $post->save();
            }
        });

        $this->info(($apply ? 'Updated' : 'Would update')." {$changedPosts} post(s).".($apply ? '' : ' Run again with --apply to save.'));

        return self::SUCCESS;
    }

    private static function plainText(string $html): string
    {
        $text = html_entity_decode(strip_tags($html), ENT_QUOTES | ENT_HTML5);

        return trim((string) preg_replace('/[\s\x{00A0}]+/u', ' ', $text));
    }

    /**
     * "3. Show What Is New", "7. Narrative or Meta-Analysis?", "Introduction"
     * or "Conclusion"; never a sentence ending in a full stop.
     */
    private static function isSectionTitle(string $text): bool
    {
        if (in_array(strtolower($text), ['introduction', 'conclusion'], true)) {
            return true;
        }

        return mb_strlen($text) <= 100
            && preg_match('/^\d{1,2}\.\s+\S/u', $text) === 1
            && preg_match('/[.!]$/u', $text) !== 1;
    }
}
