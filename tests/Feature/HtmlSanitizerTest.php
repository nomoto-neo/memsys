<?php

namespace Tests\Feature;

use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * エディタの本文に埋め込んだ動画（safe_html()）。許可した動画は全画面で見られ、ほかのサイトのものは出さない。
 */
class HtmlSanitizerTest extends TestCase
{
    /** 許可している動画の埋め込み用URL */
    public static function allowedVideos(): array
    {
        return [
            'YouTube' => ['https://www.youtube.com/embed/abc'],
            'スキームの無いYouTube' => ['//www.youtube.com/embed/abc'],
            'YouTubeのプライバシー強化モード' => ['https://www.youtube-nocookie.com/embed/abc'],
            'Vimeo' => ['https://player.vimeo.com/video/123'],
        ];
    }

    #[DataProvider('allowedVideos')]
    public function test_allowed_video_can_be_shown_in_full_screen(string $src): void
    {
        // 属性が付いていても、消えたまま保存されていても、同じHTMLになる
        foreach ([' allowfullscreen', ''] as $attribute) {
            $html = safe_html('<p><iframe src="'.$src.'" width="640" height="360"'.$attribute.'></iframe></p>');

            $this->assertStringContainsString('src="'.$src.'"', $html);
            $this->assertStringContainsString('width="640"', $html);
            $this->assertSame(1, substr_count($html, ' allowfullscreen='));

            // 保存と表示で2回通しても変わらない
            $this->assertSame($html, safe_html($html));
        }
    }

    public function test_other_iframe_is_not_shown(): void
    {
        $html = safe_html('<iframe src="https://evil.example/embed/abc" allowfullscreen onload="alert(1)"></iframe>');

        $this->assertStringNotContainsString('src=', $html);
        $this->assertStringNotContainsString('allowfullscreen', $html);
        $this->assertStringNotContainsString('onload', $html);
    }
}
