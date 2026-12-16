<?php

declare(strict_types=1);

namespace App\Http;

use App\Draft\Commands\GenerateDraft;
use App\Draft\Draft;
use App\Event\BanMode;
use App\Event\BanSettings;
use App\Event\Commands\CreateEvent;
use App\Event\Event;
use App\Event\TieBreak;
use App\Event\VoteScope;
use App\Testing\CompletesDrafts;
use App\Testing\Factories\DraftSettingsFactory;
use App\Testing\TestCase;
use App\TwilightImperium\Edition;
use PHPUnit\Framework\Attributes\After;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;

class LanguageTest extends TestCase
{
    use CompletesDrafts;

    private const ROOT = __DIR__ . '/../../';

    private ?Draft $draft = null;
    private ?Event $event = null;

    #[After]
    protected function cleanUp(): void
    {
        Language::use(null);
        unset($_COOKIE[Language::COOKIE]);
        if ($this->draft != null) {
            app()->repository->delete($this->draft->id);
        }
        if ($this->event != null) {
            app()->events()->delete($this->event->id);
        }
        if (file_exists('tmp/test-drafts/history.jsonl')) {
            unlink('tmp/test-drafts/history.jsonl');
        }
    }

    #[Test]
    public function theCookieDecides(): void
    {
        $this->assertSame('en', Language::current());

        $_COOKIE[Language::COOKIE] = 'de';
        $this->assertSame('de', Language::current());
        $this->assertSame('Schlachtschiff', t('Dreadnought'));

        foreach (['fr', '', '../de', ['de']] as $nonsense) {
            $_COOKIE[Language::COOKIE] = $nonsense;
            $this->assertSame('en', Language::current());
            $this->assertSame('Dreadnought', t('Dreadnought'));
        }
    }

    #[Test]
    public function textsAreTranslated(): void
    {
        Language::use('de');
        $this->assertSame('Runde 3 hat begonnen', t('Round %s started', 3));
        // the same word with two meanings
        $this->assertSame('Kriegsführung', t('Warfare'));
        $this->assertSame('Militärtechnik', t('Warfare|color'));
        // what isn't translated stays English
        $this->assertSame('100% something new', t('100% something new'));
        $this->assertSame('Something new', t('Something new|color'));
        $this->assertSame('', t(''));
        $this->assertSame('1 Träger, 2 Kreuzer, 3 something new', t_list('1 carrier, 2 cruisers, 3 something new'));
        $this->assertSame('2.', ordinal(2));

        Language::use('en');
        $this->assertSame('Round 3 started', t('Round %s started', 3));
        $this->assertSame('Warfare', t('Warfare|color'));
        $this->assertSame('1 carrier, 2 cruisers', t_list('1 carrier, 2 cruisers'));
        $this->assertSame('2nd', ordinal(2));
        $this->assertSame([], Language::forScripts());
    }

    /** @return iterable<string, array{string}> */
    public static function translations(): iterable
    {
        foreach (array_keys(array_diff_key(Language::ALL, [Language::DEFAULT => ''])) as $language) {
            yield Language::ALL[$language] => [$language];
        }
    }

    /** @return array<string, string> */
    private static function texts(string $language, string $file): array
    {
        return json_decode((string) file_get_contents(self::ROOT . 'data/' . $language . '/' . $file . '.json'), true, flags: JSON_THROW_ON_ERROR);
    }

    /**
     * Everything that's written as t('...') in these files
     *
     * @param array<string> $files
     *
     * @return array<string>
     */
    private static function textsInCode(array $files): array
    {
        $texts = [];
        foreach ($files as $file) {
            preg_match_all('/(?<![\w>$.:])t\(\s*(?:\'((?:[^\'\\\\]|\\\\.)*)\'|"((?:[^"\\\\]|\\\\.)*)")/', (string) file_get_contents($file), $matches);
            array_push($texts, ...array_map(stripslashes(...), array_filter([...$matches[1], ...$matches[2]])));
        }

        return array_values(array_unique($texts));
    }

    #[Test]
    #[DataProvider('translations')]
    public function nothingInTheCodeIsMissing(string $language): void
    {
        $php = array_filter(
            [...(array) glob(self::ROOT . 'templates/*.php'), ...(array) glob(self::ROOT . 'app/*/*.php'), ...(array) glob(self::ROOT . 'app/*/*/*.php')],
            fn (string $file) => ! str_ends_with($file, 'Test.php'),
        );
        $inPages = self::textsInCode($php);
        $inScripts = self::textsInCode(array_diff((array) glob(self::ROOT . 'js/*.js'), [self::ROOT . 'js/vendor.js']));
        $this->assertGreaterThan(300, count($inPages));
        $this->assertGreaterThan(150, count($inScripts));

        $known = fn (string ...$files) => array_keys(array_merge(...array_map(fn ($file) => self::texts($language, $file), $files)));
        $this->assertSame([], array_values(array_diff($inPages, $known('factions', 'names', 'cards', 'interface'))));
        $this->assertSame([], array_values(array_diff($inScripts, $known('factions', 'scripts'))));
    }

    #[Test]
    #[DataProvider('translations')]
    public function translationsFitTheOriginals(string $language): void
    {
        $all = [];
        foreach (['factions', 'names', 'cards', 'interface', 'scripts'] as $file) {
            foreach (self::texts($language, $file) as $original => $translation) {
                $this->assertNotSame('', trim($translation), $original);
                // "%1$s" and "%2$s" can change places, but none of them can be missing
                $values = fn (string $text) => preg_match_all('/%(\d+\$)?s/', $text);
                $this->assertSame($values($original), $values($translation), $original);
                $tags = fn (string $text) => preg_match_all('/<[^>]*>/', $text, $matches) ? $matches[0] : [];
                $this->assertSame($tags($original), $tags($translation), $original);

                if ($file != 'scripts') {
                    $this->assertSame($all[$original] ?? $translation, $translation, "\"$original\" is translated in two files");
                    $all[$original] = $translation;
                }
            }
        }
    }

    #[Test]
    #[DataProvider('translations')]
    public function longTextsHaveTheSameParts(string $language): void
    {
        foreach (['rules-game', 'rules-credits', 'faq'] as $template) {
            $tags = function (string $language) use ($template): array {
                preg_match_all('/<(\/?[a-z0-9]+)/', (string) file_get_contents(self::ROOT . "templates/$template.$language.php"), $matches);

                return array_count_values($matches[1]);
            };
            $this->assertEquals($tags(Language::DEFAULT), $tags($language), $template);
        }
    }

    /** @return array<string> what visitors can read on a page, without the originals of translated names */
    private static function sentences(string $html): array
    {
        $html = preg_replace('/<script\b.*?<\/script>|<style\b.*?<\/style>|<small class="original".*?<\/small>/s', '', $html);
        preg_match_all('/(?:title|placeholder|aria-label)="([^"]*)"/', (string) $html, $attributes);
        $texts = array_map(
            fn (string $text) => trim((string) preg_replace('/\s+/', ' ', html_entity_decode($text))),
            [...(array) preg_split('/<[^>]+>/', (string) $html), ...$attributes[1]],
        );

        // names can be the same in every language, also lists of them: "Harka Leeds / Odlynn Myrr"
        return array_values(array_filter($texts, fn (string $text) => preg_match('/\s[a-z]{2}/', $text) && str_word_count($text) > (preg_match('/[.?!]$/', $text) ? 2 : 5)));
    }

    /** Compares a page in English with the translated one */
    private function assertTranslated(string $language, string $route, int $minimum): void
    {
        Language::use(Language::DEFAULT);
        $english = app()->handlerForRequest($route)->handle()->getBody();
        $this->assertStringContainsString('<html lang="en"', $english);
        $this->assertStringNotContainsString('class="original"', $english);

        Language::use($language);
        $translated = app()->handlerForRequest($route)->handle()->getBody();
        $this->assertStringContainsString('<html lang="' . $language . '"', $translated);

        $this->assertGreaterThan($minimum, count(self::sentences($english)), $route);
        $this->assertSame([], array_values(array_intersect(self::sentences($translated), self::sentences($english))), $route);
    }

    /** @return iterable<string, array{string, int, BanSettings}> */
    public static function votes(): iterable
    {
        foreach (array_keys(array_diff_key(Language::ALL, [Language::DEFAULT => ''])) as $language) {
            yield $language . ', one table' => [$language, 1, new BanSettings(1)];
            yield $language . ', tables vote together' => [$language, 2, new BanSettings(2, VoteScope::SHARED, TieBreak::SPLIT)];
            yield $language . ', tables vote on their own' => [$language, 2, new BanSettings(1, VoteScope::TABLE)];
            yield $language . ', points' => [$language, 2, new BanSettings(2, VoteScope::SHARED, TieBreak::BOTH, BanMode::WEIGHTED)];
            yield $language . ', in turns' => [$language, 2, new BanSettings(1, VoteScope::SHARED, mode: BanMode::TURNS)];
            yield $language . ', in secret' => [$language, 2, new BanSettings(2, VoteScope::TABLE, mode: BanMode::SECRET)];
        }
    }

    #[Test]
    #[DataProvider('votes')]
    public function theVotingPageIsTranslated(string $language, int $tables, BanSettings $bans): void
    {
        $this->event = (new CreateEvent(DraftSettingsFactory::make([
            'name' => 'Test',
            'playerNames' => ['Amy', 'Ben', 'Cat', 'Dan', 'Eve', 'Fay'],
            'numberOfSlices' => 7,
            'numberOfFactions' => 12,
            'customFactions' => [],
            'minimumLegendaryPlanets' => 0,
            'minimumTwoAlphaBetaWormholes' => false,
        ]), $tables, $bans))->handle();

        $this->assertTranslated($language, '/e/' . $this->event->id, 5);
        $this->assertSame('Diesen Zugangscode hat niemand', $this->errorFor('/api/event/restore', ['event' => $this->event->id, 'secret' => 'nope']));
    }

    private function errorFor(string $route, array $data): string
    {
        $_POST = $data;

        try {
            return json_decode(app()->handlerForRequest($route)->handle()->getBody(), true)['error'];
        } finally {
            $_POST = [];
        }
    }

    #[Test]
    #[DataProvider('translations')]
    public function noSentenceIsLeftInEnglish(string $language): void
    {
        $editions = [Edition::BASE_GAME, Edition::PROPHECY_OF_KINGS, Edition::THUNDERS_EDGE];
        $this->draft = (new GenerateDraft(DraftSettingsFactory::make([
            'name' => 'Test',
            'playerNames' => ['Amy', 'Ben', 'Cat', 'Dan'],
            'numberOfSlices' => 6,
            'numberOfFactions' => 9,
            'tileSets' => $editions,
            'factionSets' => $editions,
            'customFactions' => [],
            'minimumLegendaryPlanets' => 2,
            'minimumTwoAlphaBetaWormholes' => false,
        ])))->handle();

        app()->repository->save($this->draft);
        foreach (['' => 15, '/game' => 0, '/components' => 0] as $page => $minimum) {
            $this->assertTranslated($language, '/d/' . $this->draft->id . $page, $minimum);
        }

        $this->completeDraft($this->draft);
        app()->repository->save($this->draft);
        foreach (['' => 15, '/game' => 2, '/components' => 3] as $page => $minimum) {
            $this->assertTranslated($language, '/d/' . $this->draft->id . $page, $minimum);
        }
        $this->assertTranslated($language, '/rules', 500);
        $this->assertTranslated($language, '/', 100);
        $this->assertTranslated($language, '/d/doesnotexist', 0);
    }
}
