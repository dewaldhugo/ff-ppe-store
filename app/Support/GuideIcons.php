<?php

declare(strict_types=1);

namespace App\Support;

/**
 * The two outline icons of the buying guides: a ruler for sizes and a shield with a tick for features and standards (Heroicons, MIT,
 * style outline paths on a 24 x 24 grid). One definition, used by the cards of the home page's buying guides (`icon` in
 * config/homepage.php) and by the Tools links beside the header's search box, so the same page has the same icon in both places.
 */
final class GuideIcons
{
    /** @var array<string, list<string>> */
    public const array PATHS = [
        'ruler' => [
            'M3.75 7.5h16.5a.75.75 0 0 1 .75.75v7.5a.75.75 0 0 1-.75.75H3.75a.75.75 0 0 1-.75-.75v-7.5a.75.75 0 0 1 .75-.75Z',
            'M7.5 7.5v3M12 7.5v4.5M16.5 7.5v3',
        ],
        'shield' => [
            'M9 12.75 11.25 15 15 9.75m-3-7.036A11.959 11.959 0 0 1 3.598 6 11.99 11.99 0 0 0 3 9.749c0 5.592 3.824 10.29 9 11.623 5.176-1.332 9-6.03 9-11.622 0-1.31-.21-2.571-.598-3.751h-.152c-3.196 0-6.1-1.248-8.25-3.285Z',
        ],
        'play-circle' => [
            'M21 12a9 9 0 1 1-18 0 9 9 0 0 1 18 0Z',
            'M15.91 11.672a.375.375 0 0 1 0 .656l-5.603 3.113a.375.375 0 0 1-.557-.328V8.887c0-.286.307-.466.557-.327l5.603 3.112Z',
        ],
        'check-circle' => [
            'M9 12.75 11.25 15 15 9.75M21 12a9 9 0 1 1-18 0 9 9 0 0 1 18 0Z',
        ],
        'clipboard-check' => [
            'M11.35 3.836c-.065.21-.1.433-.1.664 0 .414.336.75.75.75h4.5a.75.75 0 0 0 .75-.75 2.25 2.25 0 0 0-.1-.664m-5.8 0A2.251 2.251 0 0 1 13.5 2.25H15c1.012 0 1.867.668 2.15 1.586m-5.8 0c-.376.023-.75.05-1.124.08C9.095 4.01 8.25 4.973 8.25 6.108V8.25m8.9-4.414c.376.023.75.05 1.124.08 1.131.094 1.976 1.057 1.976 2.192V16.5A2.25 2.25 0 0 1 18 18.75h-2.25m-7.5-10.5H4.875c-.621 0-1.125.504-1.125 1.125v11.25c0 .621.504 1.125 1.125 1.125h9.75c.621 0 1.125-.504 1.125-1.125V18.75m-7.5-10.5h6.375c.621 0 1.125.504 1.125 1.125v9.375m-8.25-3 1.5 1.5 3-3.75',
        ],
    ];

    /** The icon of each Tools link in the header: the size guide's ruler, the technical features' shield, the PPE scorecard's clipboard, the videos' play button and the wear trials' tick. */
    public const array TOOLS = [
        'size-guide' => 'ruler',
        'technical-features' => 'shield',
        'scorecard' => 'clipboard-check',
        'video' => 'play-circle',
        'wear-trials' => 'check-circle',
    ];

    /**
     * The paths of the icon for a Tools link (`size-guide` or `technical-features`), or none for a name that has no icon.
     *
     * @return list<string>
     */
    public static function forTool(string $name): array
    {
        return self::PATHS[self::TOOLS[$name] ?? ''] ?? [];
    }
}
