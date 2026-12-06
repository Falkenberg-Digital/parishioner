<?php

declare(strict_types=1);

namespace Tests\Gates;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use RuntimeException;
use Tests\Support\Requirement;
use Tooling\Colour;
use Tooling\Files;
use Tooling\Logo;
use Tooling\Result;

#[CoversClass(Logo::class)]
#[CoversClass(Colour::class)]
#[CoversClass(Files::class)]
#[CoversClass(Result::class)]
final class LogoTest extends TestCase
{
    use TemporaryProject;

    private const string SHAPES = '{"viewBox": [0, 0, 100, 100], "polygons": [
        {"part": "wall", "points": "10,90 50,90 50,50 10,50"},
        {"part": "wall-shade", "points": "50,90 90,90 90,50 50,50"},
        {"part": "roof", "points": "10,50 30,10 50,50"},
        {"part": "roof-shade", "points": "50,50 70,10 90,50"},
        {"part": "opening", "points": "20,90 30,90 30,70"}
    ], "lines": [{"part": "cross", "from": [30, 10], "to": [30, 2]}]}';

    private const string LIGHT = '--background: oklch(1 0 0); --sidebar: oklch(0.985 0 0);
        --logo-wall: oklch(0.96 0.012 262); --logo-wall-shade: oklch(0.85 0.035 260);
        --logo-roof: oklch(0.54 0.143 261); --logo-roof-shade: oklch(0.43 0.12 261);
        --logo-opening: oklch(0.29 0.062 264); --logo-cross: oklch(0.65 0.13 75);';

    private const string DARK = '--background: oklch(0.145 0 0); --sidebar: oklch(0.205 0 0);
        --logo-wall: oklch(0.9 0.02 262); --logo-wall-shade: oklch(0.74 0.045 260);
        --logo-roof: oklch(0.66 0.14 261); --logo-roof-shade: oklch(0.56 0.13 261);
        --logo-opening: oklch(0.27 0.055 264); --logo-cross: oklch(0.8 0.15 82);';

    private function logo(string $light = self::LIGHT, string $dark = self::DARK, string $shapes = self::SHAPES): Logo
    {
        return new Logo($this->project([
            Logo::SHAPES => $shapes,
            Logo::TOKENS => ":root {\n    /* tokens */\n    {$light}\n}\n\n.dark {\n    {$dark}\n}\n",
        ]));
    }

    private static function assertFails(Result $result, string $message): void
    {
        self::assertFalse($result->passed(), 'The gate passed, but should report: '.$message);
        self::assertStringContainsString($message, implode("\n", $result->violations()));
    }

    #[Requirement('NFR-A11Y-009')]
    public function test_the_logo_tokens_of_both_themes_pass(): void
    {
        $result = $this->logo()->contrast();

        self::assertTrue($result->passed(), implode("\n", $result->violations()));
        self::assertSame(['pairs checked' => 2 * (6 + 2 + 2)], $result->metrics());
    }

    #[Requirement('NFR-A11Y-009')]
    public function test_a_cross_too_pale_on_the_light_page_fails(): void
    {
        $light = str_replace('--logo-cross: oklch(0.65 0.13 75)', '--logo-cross: oklch(0.76 0.147 81)', self::LIGHT);

        self::assertFails($this->logo($light)->contrast(), 'light theme: --logo-cross against --background is');
    }

    #[Requirement('NFR-A11Y-009')]
    public function test_a_roof_too_dark_on_the_dark_sidebar_fails(): void
    {
        $dark = str_replace('--logo-roof-shade: oklch(0.56 0.13 261)', '--logo-roof-shade: oklch(0.43 0.12 261)', self::DARK);

        self::assertFails($this->logo(dark: $dark)->contrast(), 'dark theme: --logo-roof-shade against --sidebar is');
    }

    #[Requirement('NFR-A11Y-009')]
    public function test_openings_must_stand_out_from_both_walls(): void
    {
        $dark = str_replace('--logo-opening: oklch(0.27 0.055 264)', '--logo-opening: oklch(0.6 0.05 264)', self::DARK);

        $result = $this->logo(dark: $dark)->contrast();

        self::assertFails($result, 'dark theme: --logo-opening against --logo-wall is');
        self::assertFails($result, 'dark theme: --logo-opening against --logo-wall-shade is');
    }

    #[Requirement('NFR-A11Y-009')]
    public function test_neighbouring_faces_must_differ(): void
    {
        $light = str_replace('--logo-wall-shade: oklch(0.85 0.035 260)', '--logo-wall-shade: oklch(0.93 0.012 262)', self::LIGHT);
        $light = str_replace('--logo-roof-shade: oklch(0.43 0.12 261)', '--logo-roof-shade: oklch(0.52 0.143 261)', $light);

        $result = $this->logo($light)->contrast();

        self::assertFails($result, 'light theme: --logo-wall against --logo-wall-shade is 1.');
        self::assertFails($result, 'light theme: --logo-roof against --logo-roof-shade is 1.');
        self::assertCount(2, $result->violations());
    }

    public function test_a_missing_token_names_the_token_and_theme(): void
    {
        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('tokens.css defines no --logo-cross in the dark theme.');

        $this->logo(dark: str_replace('--logo-cross: oklch(0.8 0.15 82);', '', self::DARK))->contrast();
    }

    public function test_tokens_are_read_per_theme_without_comments(): void
    {
        $logo = $this->logo();

        self::assertSame('oklch(1 0 0)', $logo->tokens('light')['background']);
        self::assertSame('oklch(0.145 0 0)', $logo->tokens('dark')['background']);
        self::assertArrayNotHasKey('tokens', $logo->tokens('light'));
    }

    #[Requirement('NFR-MNT-018')]
    public function test_the_favicon_has_every_shape_with_the_colours_of_both_themes(): void
    {
        $svg = $this->logo()->svg();

        self::assertStringStartsWith('<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 100 100">', $svg);
        self::assertSame(5, substr_count($svg, '<polygon '));
        self::assertStringContainsString('<polygon class="opening" points="20,90 30,90 30,70"/>', $svg);
        self::assertStringContainsString('<line class="cross" x1="30" y1="10" x2="30" y2="2"/>', $svg);
        [$light, $dark] = explode('@media (prefers-color-scheme:dark)', $svg);
        self::assertStringContainsString('.cross{fill:'.Colour::hex(Colour::parse('oklch(0.65 0.13 75)')), $light);
        self::assertStringContainsString('.cross{fill:'.Colour::hex(Colour::parse('oklch(0.8 0.15 82)')), $dark);
        self::assertStringContainsString('Do not edit.', $svg);
        self::assertSame($svg, $this->logo()->svg(), 'The favicon is generated the same way every time.');
    }

    #[Requirement('NFR-MNT-018')]
    public function test_the_raster_icons_are_a_32_pixel_ico_and_an_opaque_180_pixel_png(): void
    {
        $rasters = $this->logo()->rasters();

        self::assertSame(array_keys(Logo::RASTERS), array_keys($rasters));
        $ico = $rasters['public/favicon.ico'];
        self::assertStringStartsWith("\x00\x00\x01\x00\x01\x00\x20\x20", $ico);
        $favicon = Logo::decode($ico);
        self::assertNotNull($favicon);
        self::assertSame(32, imagesx($favicon));
        self::assertSame(127, (imagecolorat($favicon, 0, 0) >> 24) & 0x7F, 'The favicon has a transparent corner.');

        $touch = Logo::decode($rasters['public/apple-touch-icon.png']);
        self::assertNotNull($touch);
        self::assertSame([180, 180], [imagesx($touch), imagesy($touch)]);
        self::assertSame(0, (imagecolorat($touch, 0, 0) >> 24) & 0x7F, 'The touch icon is opaque.');
        self::assertSame(0xFFFFFF, imagecolorat($touch, 0, 0) & 0xFFFFFF, 'Its margin is the light background.');
    }

    #[Requirement('NFR-MNT-018')]
    public function test_the_icons_are_drawn_in_the_light_theme_colours(): void
    {
        $image = $this->logo()->draw(100, false);

        // The middle of the light wall, the shaded wall and the roof.
        foreach ([[30, 60, 'wall'], [70, 60, 'wall-shade'], [30, 40, 'roof']] as [$x, $y, $part]) {
            $rgb = imagecolorat($image, $x, $y) & 0xFFFFFF;
            self::assertSame(Colour::hex($this->logo()->colour('light', $part)), sprintf('#%06x', $rgb), $part);
        }
    }

    #[Requirement('NFR-MNT-018')]
    public function test_same_pixels_ignores_the_encoding_but_not_the_picture(): void
    {
        $logo = $this->logo();
        $png = $logo->rasters()['public/apple-touch-icon.png'];
        $image = Logo::decode($png);
        self::assertNotNull($image);
        ob_start();
        imagepng($image, null, 1);
        $recoded = (string) ob_get_clean();

        self::assertNotSame($png, $recoded);
        self::assertTrue(Logo::samePixels($png, $recoded));
        self::assertTrue(Logo::samePixels($logo->rasters()['public/favicon.ico'], $logo->rasters()['public/favicon.ico']));

        $other = $this->logo(str_replace('--logo-roof: oklch(0.54 0.143 261)', '--logo-roof: oklch(0.6 0.143 261)', self::LIGHT));
        self::assertFalse(Logo::samePixels($png, $other->rasters()['public/apple-touch-icon.png']));
        self::assertFalse(Logo::samePixels($png, $logo->rasters()['public/favicon.ico']), 'Different sizes differ.');
        self::assertFalse(Logo::samePixels($png, 'not an image'));
        self::assertNull(Logo::decode("\x00\x00\x01\x00garbage"));
    }

    public function test_shapes_name_known_parts_only(): void
    {
        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('every shape names one of the parts');

        $this->logo(shapes: str_replace('"part": "wall"', '"part": "steeple"', self::SHAPES));
    }

    public function test_a_polygon_needs_three_points(): void
    {
        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('a polygon needs at least three points');

        $this->logo(shapes: str_replace('"20,90 30,90 30,70"', '"20,90 30,90"', self::SHAPES));
    }

    public function test_a_view_box_needs_four_numbers(): void
    {
        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('viewBox needs 4 numbers');

        $this->logo(shapes: str_replace('[0, 0, 100, 100]', '[0, 0, 100]', self::SHAPES));
    }

    #[Requirement('NFR-A11Y-009')]
    public function test_the_real_logo_tokens_pass(): void
    {
        $logo = new Logo(dirname(__DIR__, 2));

        $result = $logo->contrast();
        self::assertTrue($result->passed(), implode("\n", $result->violations()));
    }
}
