<?php

declare(strict_types=1);

namespace App\Http;

use App\Draft\Draft;
use App\Event\Event;

/**
 * The links at the top of every page (at the bottom on phones).
 */
class Navigation
{
    /** Always visible */
    public const BAR = 'bar';
    /** In the bar on wide screens, in the menu on phones */
    public const WIDE = 'wide';
    /** Only in the menu behind "More" */
    public const MENU = 'menu';

    /** Parts of the same page, links to them don't have to load anything */
    private const TABS = [
        'setup' => ['generator', 'rules', 'tutorials', 'downloads', 'faq', 'credits'],
        'draft' => ['draft', 'map', 'regen', 'log', 'config', 'session', 'rules', 'tutorials', 'downloads', 'faq', 'credits'],
    ];

    private const ICONS = [
        'new' => '<path d="M12 5v14M5 12h14"/>',
        'history' => '<circle cx="12" cy="12" r="9"/><path d="M12 7v5l3 2"/>',
        'rules' => '<path d="M12 6c-2-1.5-5-2-8-2v14c3 0 6 .5 8 2 2-1.5 5-2 8-2V4c-3 0-6 .5-8 2zM12 6v14"/>',
        'draft' => '<rect x="8" y="3" width="12" height="15" rx="2"/><path d="M16 21H6a2 2 0 0 1-2-2V7"/>',
        'map' => '<path d="M12 2.5l8.2 4.75v9.5L12 21.5l-8.2-4.75v-9.5zM12 8l3.5 2v4L12 16l-3.5-2v-4z"/>',
        'regen' => '<path d="M4 12a8 8 0 0 1 14-5.3L20 8M20 3v5h-5M20 12a8 8 0 0 1-14 5.3L4 16M4 21v-5h5"/>',
        'game' => '<path d="M5 21V4h13l-3 4 3 4H5"/>',
        'components' => '<path d="M11 6h9M11 12h9M11 18h9M4 6l1.5 1.5L8 5M4 12l1.5 1.5L8 11M4 18l1.5 1.5L8 17"/>',
        'event' => '<circle cx="9" cy="8" r="3"/><path d="M3 20c0-3.5 2.7-6 6-6s6 2.5 6 6M16 5.2a3 3 0 0 1 0 5.6M18 14.5c1.8.9 3 2.9 3 5.5"/>',
        'overview' => '<rect x="4" y="4" width="6.5" height="6.5" rx="1"/><rect x="13.5" y="4" width="6.5" height="6.5" rx="1"/><rect x="4" y="13.5" width="6.5" height="6.5" rx="1"/><rect x="13.5" y="13.5" width="6.5" height="6.5" rx="1"/>',
        'log' => '<path d="M9 6h11M9 12h11M9 18h11M4 6h1M4 12h1M4 18h1"/>',
        'config' => '<path d="M4 7h9M19 7h1M4 17h1M11 17h9"/><circle cx="16" cy="7" r="3"/><circle cx="8" cy="17" r="3"/>',
        'session' => '<circle cx="8" cy="15" r="4"/><path d="M11 12l8-8M15.5 7.5l3 3"/>',
        'tutorials' => '<path d="M7 4l13 8-13 8z"/>',
        'downloads' => '<path d="M6 3h8l4 4v14H6zM14 3v4h4M12 10v7M9 14l3 3 3-3"/>',
        'credits' => '<path d="M12 20c-4.5-3.2-8-6.3-8-10.2A4.3 4.3 0 0 1 12 7.4a4.3 4.3 0 0 1 8 2.4c0 3.9-3.5 7-8 10.2z"/>',
        'faq' => '<circle cx="12" cy="12" r="9"/><path d="M9.5 9.5a2.5 2.5 0 1 1 3.5 2.3c-.7.4-1 .9-1 1.7M12 17h.01"/>',
        'more' => '<path d="M5 12h.01M12 12h.01M19 12h.01" stroke-width="3"/>',
        'install' => '<path d="M12 3v12M7 10l5 5 5-5M4 21h16"/>',
        'qr' => '<path d="M4 4h6v6H4zM14 4h6v6h-6zM4 14h6v6H4zM14 14h2v2h-2zM18 18h2v2h-2zM14 19h1M19 14h1"/>',
        'sound' => '<path d="M4 9v6h4l5 4V5L8 9zM16.5 9a4 4 0 0 1 0 6M19 6.5a8 8 0 0 1 0 11"/>',
        'bell' => '<path d="M6 17v-6a6 6 0 0 1 12 0v6l2 2H4zM10 21.5h4"/>',
        'admin' => '<path d="M12 3l7.5 3v5.5c0 4.5-3 7.8-7.5 9.5-4.5-1.7-7.5-5-7.5-9.5V6z"/>',
    ];

    public static function icon(string $name): string
    {
        return '<svg class="icon" viewBox="0 0 24 24" aria-hidden="true">' . self::ICONS[$name] . '</svg>';
    }

    /**
     * @param string $page the page that's shown: setup, draft, game, components, rules, event, overview, history or error
     *
     * @return array<string, array{label: string, href: string, place: string, active: bool, hidden: bool}>
     */
    public static function items(string $page, ?Draft $draft = null, ?Event $event = null): array
    {
        $items = match (true) {
            $draft != null => self::ofDraft($draft),
            $event != null => self::ofEvent($event),
            default => [
                'new' => ['New draft', url(''), self::BAR],
                'history' => ['History', url('stats'), self::BAR],
                'rules' => ['Rules', url('rules'), self::BAR],
                'tutorials' => ['Tutorials', url('#tutorials'), self::WIDE],
                'downloads' => ['Downloads', url('#downloads'), self::WIDE],
                'faq' => ['FAQ', url('#faq'), self::MENU],
                'credits' => ['Credits', url('#credits'), self::MENU],
            ],
        };

        $tabs = self::TABS[$page] ?? [];
        $active = $page == 'setup' ? 'new' : $page;
        $result = [];
        foreach ($items as $id => [$label, $href, $place]) {
            $tab = $id == 'new' ? 'generator' : $id;
            $result[$id] = [
                'label' => $label,
                'href' => in_array($tab, $tabs) ? '#' . $tab : $href,
                'place' => $place,
                'active' => $id == $active,
                // the draft page shows these as soon as they can be used
                'hidden' => $draft != null && (
                    (in_array($id, ['game', 'components']) && ! $draft->isDone) || $id == 'regen'
                ),
            ];
        }

        return $result;
    }

    /** @return array<string, array{string, string, string}> label, link and place */
    private static function ofDraft(Draft $draft): array
    {
        $url = url('d/' . $draft->id);

        return array_filter([
            'draft' => ['Draft', $url, self::BAR],
            'map' => ['Map', $url . '#map', self::BAR],
            'regen' => $draft->canRegenerate() ? ['Regenerate', $url . '#regen', self::WIDE] : null,
            'game' => ['Game', $url . '/game', self::BAR],
            'components' => ['Checklist', $url . '/components', self::WIDE],
            'rules' => ['Rules', url('rules?draft=' . $draft->id), self::BAR],
            'event' => $draft->eventId != null ? ['All tables', url('e/' . $draft->eventId), self::WIDE] : null,
            'log' => ['Log', $url . '#log', self::MENU],
            'session' => ['Session', $url . '#session', self::MENU],
            'config' => ['Settings used', $url . '#config', self::MENU],
            'history' => ['History', url('stats'), self::WIDE],
            'tutorials' => ['Tutorials', url('#tutorials'), self::MENU],
            'downloads' => ['Downloads', url('#downloads'), self::MENU],
            'faq' => ['FAQ', url('#faq'), self::MENU],
            'credits' => ['Credits', url('#credits'), self::MENU],
            'new' => ['New draft', url(''), self::MENU],
        ]);
    }

    /** @return array<string, array{string, string, string}> label, link and place */
    private static function ofEvent(Event $event): array
    {
        return [
            'event' => ['Tables', url('e/' . $event->id), self::BAR],
            'overview' => ['Overview', url('e/' . $event->id . '/overview'), self::BAR],
            'rules' => ['Rules', url('rules'), self::BAR],
            'history' => ['History', url('stats'), self::WIDE],
            'tutorials' => ['Tutorials', url('#tutorials'), self::MENU],
            'downloads' => ['Downloads', url('#downloads'), self::MENU],
            'faq' => ['FAQ', url('#faq'), self::MENU],
            'credits' => ['Credits', url('#credits'), self::MENU],
            'new' => ['New draft', url(''), self::MENU],
        ];
    }
}