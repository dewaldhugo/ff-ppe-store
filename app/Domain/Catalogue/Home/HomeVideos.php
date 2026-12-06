<?php

declare(strict_types=1);

namespace App\Domain\Catalogue\Home;

use App\Models\HomeVideo;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Schema;

/**
 * The videos the home page and the Videos page show. They are the ones added in the admin (Home videos), active ones in their
 * position order; while none have been added at all, the list in config/homepage.php (`videos`) is used, so the page was never
 * empty. Each is an array with `label`, `src` (a #t=1 fragment makes the player show the frame one second in), `caption`, and
 * `link` (a route name that exists and a label) when it has one.
 */
final class HomeVideos
{
    /** The pages that a video may link to, by route name, for the admin's drop-down. */
    public const array LINKS = [
        'shop' => 'Shop safety footwear',
        'technical-features' => 'See the technical features',
        'size-guide' => 'Find your size',
        'wear-trials' => 'Ask about wear trials',
        'ppe-health-check' => 'Take the PPE Health Check',
        'contact' => 'Contact us',
    ];

    /**
     * Whether text typed in the admin can be a video's link: the name of a page of the site, a path on this site (/shop/safety-footwear),
     * or a full web address (https://...). Nothing else, so a link can never be a javascript: or data: address.
     */
    public static function isLink(string $value): bool
    {
        $value = trim($value);

        if ($value === '') {
            return false;
        }

        if (Route::has($value)) {
            return true;
        }

        if (str_starts_with($value, '/') && ! str_starts_with($value, '//')) {
            return preg_match('#^/[A-Za-z0-9\-._~%/?\#=&+,:;@!$\'()*\[\]]*$#', $value) === 1;
        }

        return preg_match('#^https?://#i', $value) === 1 && filter_var($value, FILTER_VALIDATE_URL) !== false;
    }

    /**
     * The link under a video, from what the admin typed, or null when there is none or it is not a valid link. A page name gives
     * `route`, a path or web address gives `url`. The label is the one typed, else the page's usual wording, else "Find out more".
     *
     * @return ?array{route?: string, url?: string, label: string}
     */
    public static function link(?string $value, ?string $label): ?array
    {
        $value = trim((string) $value);

        if (! self::isLink($value)) {
            return null;
        }

        $text = filled($label) ? (string) $label : (self::LINKS[$value] ?? 'Find out more');

        return Route::has($value) ? ['route' => $value, 'label' => $text] : ['url' => $value, 'label' => $text];
    }

    /** @return list<array{label: string, src: string, caption: ?string, link: ?array{route?: string, url?: string, label: string}, loop?: bool, preload?: string}> */
    public function active(): array
    {
        if (! Schema::hasTable('home_videos') || ! HomeVideo::query()->exists()) {
            return array_values((array) config('homepage.videos', []));
        }

        return HomeVideo::query()->where('active', true)->orderBy('position')->orderBy('id')->get()
            ->map(function (HomeVideo $video): ?array {
                $address = $video->address();

                if ($address === null) {
                    return null;
                }

                $link = self::link($video->link_route, $video->link_label);

                return [
                    'label' => $video->label,
                    'src' => str_contains($address, '#') ? $address : $address.'#t=1',
                    'caption' => $video->caption,
                    'link' => $link,
                ];
            })
            ->filter()
            ->values()
            ->all();
    }
}
