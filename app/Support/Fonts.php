<?php

namespace App\Support;

use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Throwable;

/**
 * Storefront fonts chosen in Settings → Appearance. A Google font is downloaded once, on save, into
 * public/uploads/fonts/{slug}/ so pages never call Google (fast, no third-party request); an uploaded
 * .woff2/.ttf file works too. The defaults (Plus Jakarta Sans + Anek Bangla) ship with the store.
 */
class Fonts
{
    public const DEFAULT_EN = 'Plus Jakarta Sans';

    public const DEFAULT_BN = 'Anek Bangla';

    public const ENGLISH = ['Plus Jakarta Sans', 'Inter', 'Manrope', 'DM Sans', 'Outfit', 'Poppins', 'Figtree', 'Sora', 'Urbanist', 'Montserrat', 'Roboto', 'Open Sans', 'Lato', 'Nunito Sans', 'Work Sans', 'Rubik', 'Lexend'];

    public const BANGLA = ['Anek Bangla', 'Noto Sans Bengali', 'Noto Serif Bengali', 'Baloo Da 2', 'Tiro Bangla', 'Mina', 'Atma', 'Galada'];

    /** Families that ship with the store (public/store/fonts), never downloaded. */
    public const BUNDLED = ['Plus Jakarta Sans', 'Anek Bangla'];

    /**
     * Download a Google font into public/uploads/fonts and return its stylesheet path ("/uploads/fonts/x/font.css"),
     * or null when it is bundled or the download failed (the page then falls back to the system font).
     */
    public static function install(string $family): ?string
    {
        if (in_array($family, self::BUNDLED, true) || ! in_array($family, [...self::ENGLISH, ...self::BANGLA], true)) {
            return null;
        }
        $slug = Str::slug($family);
        $dir = public_path('uploads/fonts/'.$slug);
        if (File::exists($dir.'/font.css')) {
            return '/uploads/fonts/'.$slug.'/font.css';
        }

        try {
            // A modern browser user agent makes Google answer with woff2 files split by script (unicode-range).
            $css = Http::timeout(20)->withHeaders(['User-Agent' => 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/124.0 Safari/537.36'])
                ->get('https://fonts.googleapis.com/css2', ['family' => $family.':wght@300;400;500;600;700;800', 'display' => 'swap'])
                ->throw()->body();
            if (! preg_match_all('~url\((https://fonts\.gstatic\.com/[^)]+\.woff2)\)~', $css, $m)) {
                return null;
            }
            File::ensureDirectoryExists($dir);
            foreach (array_unique($m[1]) as $i => $url) {
                $file = $i.'.woff2';
                File::put($dir.'/'.$file, Http::timeout(30)->get($url)->throw()->body());
                $css = str_replace($url, $file, $css);
            }
            // Google repeats one @font-face per weight with the same file: keep the file list small but valid.
            File::put($dir.'/font.css', $css);

            return '/uploads/fonts/'.$slug.'/font.css';
        } catch (Throwable $e) {
            report($e);
            File::deleteDirectory($dir);

            return null;
        }
    }

    /**
     * Default text colours (light, dark), the same as the tokens at the top of public/store/store.css.
     * Admin → Fonts & appearance can override each side; an empty picker keeps the default.
     *
     * @var array<string, array{0: string, 1: string}>
     */
    public const COLORS = [
        'ink' => ['#16113D', '#F5F2FD'],   // headings, titles
        'tx' => ['#3A3654', '#D4CEE8'],    // body text
        'mute' => ['#68637F', '#A49EC2'],  // secondary text
        'link' => ['#7A1AA0', '#DBA8F6'],  // links and accents
    ];

    /** CSS variables for the colours the admin changed (nothing when untouched). */
    public static function colorVars(array $settings): string
    {
        $css = '';
        foreach (self::COLORS as $token => [$light, $dark]) {
            $l = self::hex($settings['color_'.$token] ?? null);
            $d = self::hex($settings['color_'.$token.'_dark'] ?? null);
            if ($l || $d) {
                $css .= ';--'.$token.':light-dark('.($l ?: $light).','.($d ?: $dark).')';
            }
        }

        return $css;
    }

    protected static function hex(mixed $value): ?string
    {
        return is_string($value) && preg_match('/^#[0-9a-fA-F]{6}$/', $value) ? strtoupper($value) : null;
    }

    /** What the page head needs: font stylesheets, custom @font-face rules and the CSS variables. */
    public static function head(): array
    {
        $s = (array) setting('appearance', []);
        $en = $s['font_en'] ?? self::DEFAULT_EN;
        $bn = $s['font_bn'] ?? self::DEFAULT_BN;
        $faces = [];
        $links = [];
        foreach (['en' => $en, 'bn' => $bn] as $key => $family) {
            if ($family === 'custom') {
                $file = $s['font_'.$key.'_file'] ?? null;
                $family = $file ? 'Store '.strtoupper($key) : ($key === 'en' ? self::DEFAULT_EN : self::DEFAULT_BN);
                if ($file) {
                    $faces[] = '@font-face{font-family:"'.$family.'";font-weight:100 900;font-display:swap;src:url("/uploads/'.ltrim($file, '/').'")}';
                }
                ${$key} = $family;
            } elseif (filled($s['font_'.$key.'_css'] ?? null)) {
                $links[] = $s['font_'.$key.'_css'];
            }
        }

        $size = min(20, max(14, (float) ($s['body_size'] ?? 16)));
        $scale = min(1.3, max(0.8, ((int) ($s['heading_scale'] ?? 100)) / 100));
        $vars = '--f:"'.$en.'","'.$bn.'",system-ui,sans-serif;--fs:'.$size.'px;--hs:'.$scale.';--hw:'.((int) ($s['heading_weight'] ?? 700)).';--bw:'.((int) ($s['body_weight'] ?? 400));
        $vars .= self::colorVars($s);

        return [
            'links' => array_unique($links),
            'css' => implode('', $faces).':root{'.$vars.'}',
            'preload_en' => $en === self::DEFAULT_EN,
            'preload_bn' => $bn === self::DEFAULT_BN,
        ];
    }
}
