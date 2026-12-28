<?php

namespace Tests\Feature;

use App\Models\Post;
use App\Support\ArticleHtml;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PostReadingTest extends TestCase
{
    use RefreshDatabase;

    public function test_imported_justify_fonts_and_spacer_paragraphs_are_tidied_for_reading(): void
    {
        $html = ArticleHtml::forReading(
            '<h3 style="text-align:justify;">Step 1</h3>'
            .'<p style="text-align: justify; color: #333; font-family: Arial; font-size: 14px; line-height: 1.2">Body text.</p>'
            .'<p>&nbsp;</p><p><br></p><p></p>'
            .'<p style="text-align:center;">Centred.</p>'
            .'<p><script>alert(1)</script>Safe.</p>'
        );

        $this->assertStringContainsString('<h3>Step 1</h3>', $html);
        $this->assertStringContainsString('<p style="color: #333;">Body text.</p>', $html);
        $this->assertStringContainsString('<p style="text-align:center;">Centred.</p>', $html);
        $this->assertStringNotContainsString('justify', $html);
        $this->assertStringNotContainsString('font-', $html);
        $this->assertStringNotContainsString('line-height', $html);
        $this->assertStringNotContainsString('script', $html);
        $this->assertSame(3, substr_count($html, '<p'));
    }

    public function test_reading_time_is_worked_out_when_the_post_has_none(): void
    {
        $words = implode(' ', array_fill(0, 650, 'word'));
        $unset = Post::factory()->create(['content' => "<p>{$words}</p>", 'reading_time' => 0]);
        $set = Post::factory()->create(['content' => "<p>{$words}</p>", 'reading_time' => 9]);

        $this->assertSame(4, $unset->readingMinutes());
        $this->assertSame(9, $set->readingMinutes());
        $this->get(route('posts.show', $unset->slug))->assertOk()->assertSee('4 min read');
    }

    public function test_section_title_paragraphs_become_headings_only_with_apply(): void
    {
        $plain = Post::factory()->create(['content' => '<p>Intro text.</p><p style="text-align:justify;">1. Start With the Funder</p>'
            .'<p>1. Read the call twice.</p><p>2. Narrative or Meta-Analysis?</p><p>Conclusion</p><p>Short closing line</p>']);
        $structured = Post::factory()->create(['content' => '<h2>Already</h2><p>2. Not touched</p>']);

        $this->artisan('posts:promote-headings')->expectsOutputToContain('Would update 1 post(s).')->assertSuccessful();
        $this->assertStringNotContainsString('<h2>', (string) $plain->fresh()->content);

        $this->artisan('posts:promote-headings', ['--apply' => true])->expectsOutputToContain('Updated 1 post(s).')->assertSuccessful();

        $this->assertSame(
            '<p>Intro text.</p><h2>1. Start With the Funder</h2><p>1. Read the call twice.</p><h2>2. Narrative or Meta-Analysis?</h2><h2>Conclusion</h2><p>Short closing line</p>',
            $plain->fresh()->content,
        );
        $this->assertSame('<h2>Already</h2><p>2. Not touched</p>', $structured->fresh()->content);
    }
}
