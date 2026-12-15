<?php

declare(strict_types=1);

namespace App\TwilightImperium;

/**
 * @todo implement a Faction enum and have arrays of enum values
 * based on editions (other data can still be fetched from the json)
 */
class Faction
{
    /**
     * @var array<string, Faction>
     */
    private static array $allFactionData;

    private const GUIDE_PLAYLIST = 'PL_CUiY1-3faKk98fDbB2nR4bFcti6Cevf';
    /** @var array<string, string> youtube video ids by faction name */
    private static ?array $guides = null;

    public function __construct(
        public readonly string $name,
        public readonly string $id,
        public readonly string $homeSystemTileNumber,
        public readonly string $linkToWiki,
        public readonly Edition $edition,
    ) {
    }

    public static function fromJson($data)
    {
        return new self(
            $data['name'],
            $data['id'],
            $data['homesystem'],
            $data['wiki'],
            self::editionFromFactionJson($data['set']),
        );
    }

    /**
     * @return array<string, Faction>
     */
    public static function all(): array
    {
        if (! isset(self::$allFactionData)) {
            $rawData = json_decode(file_get_contents('data/factions.json'), true);
            self::$allFactionData = array_map(fn ($factionData) => self::fromJson($factionData), $rawData);
        }

        return self::$allFactionData;
    }

    /**
     * Link to a video about this faction. Add new ones to data/faction-guides.json
     */
    public function guideUrl(): ?string
    {
        self::$guides ??= json_decode(file_get_contents('data/faction-guides.json'), true);

        return isset(self::$guides[$this->name])
            ? 'https://www.youtube.com/watch?v=' . self::$guides[$this->name] . '&list=' . self::GUIDE_PLAYLIST
            : null;
    }

    //
    private static function editionFromFactionJson($factionEdition): Edition
    {
        return match ($factionEdition) {
            'base' => Edition::BASE_GAME,
            'pok' => Edition::PROPHECY_OF_KINGS,
            'te' => Edition::THUNDERS_EDGE,
            'keleres' => Edition::THUNDERS_EDGE,
            'discordant' => Edition::DISCORDANT_STARS,
            'discordantexp' => Edition::DISCORDANT_STARS_PLUS,
            default => throw new \Exception('Faction has invalid set'),
        };
    }

    /**
     * @todo fix this mess
     */
    public function homesystem(): string
    {
        if(in_array($this->edition, [Edition::DISCORDANT_STARS, Edition::DISCORDANT_STARS_PLUS])) {
            return 'DS_' . $this->id;
        } else {
            return $this->homeSystemTileNumber;
        }
    }
}