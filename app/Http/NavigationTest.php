<?php

declare(strict_types=1);

namespace App\Http;

use App\Testing\TestCase;
use App\Testing\UsesTestDraft;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;

class NavigationTest extends TestCase
{
    use UsesTestDraft;

    /** @return iterable<array{string}> */
    public static function pages(): iterable
    {
        foreach (glob('templates/*.php') ?: [] as $file) {
            if (str_contains((string) file_get_contents($file), '</html>')) {
                yield basename($file) => [$file];
            }
        }
    }

    #[Test]
    #[DataProvider('pages')]
    public function everyPageHasTheNavigation(string $file): void
    {
        $content = file_get_contents($file);

        $this->assertStringContainsString("include 'templates/head.php';", $content);
        $this->assertStringContainsString("include 'templates/header.php';", $content);
        $this->assertStringContainsString("asset_url('js/nav.js')", $content);
        $this->assertStringNotContainsString('googleapis', $content, 'fonts come from this website');
    }

    #[Test]
    public function itFindsAllPages(): void
    {
        $this->assertGreaterThanOrEqual(9, count(iterator_to_array(self::pages())));
    }

    #[Test]
    public function itMarksThePageThatIsOpen(): void
    {
        foreach (['setup' => 'new', 'history' => 'history', 'rules' => 'rules', 'error' => null] as $page => $active) {
            $this->assertSame($active, array_find_key(Navigation::items($page), fn (array $i) => $i['active']));
        }
        foreach (['draft', 'game', 'components', 'rules'] as $page) {
            $this->assertSame($page, array_find_key(Navigation::items($page, $this->testDraft), fn (array $i) => $i['active']));
        }
    }

    #[Test]
    public function partsOfTheSamePageOpenWithoutLoading(): void
    {
        $this->assertSame('#generator', Navigation::items('setup')['new']['href']);
        $this->assertSame('#rules', Navigation::items('setup')['rules']['href']);
        $this->assertSame(url('rules'), Navigation::items('history')['rules']['href']);
        $this->assertSame('#map', Navigation::items('draft', $this->testDraft)['map']['href']);
        $this->assertSame(url('d/' . $this->testDraft->id . '#map'), Navigation::items('game', $this->testDraft)['map']['href']);
    }

    /** They only work if the page has that part */
    #[Test]
    public function partsThatAreLinkedExist(): void
    {
        $pages = ['generate.php' => Navigation::items('setup'), 'draft.php' => Navigation::items('draft', $this->testDraft)];
        foreach ($pages as $file => $items) {
            $content = (string) file_get_contents('templates/' . $file);
            foreach (array_filter($items, fn (array $i) => str_starts_with($i['href'], '#')) as $item) {
                $id = substr($item['href'], 1);
                $this->assertTrue(
                    str_contains($content, 'id="' . $id . '"') || str_contains($content, "'templates/$id.php'"),
                    "$file has no part called $id",
                );
            }
        }
    }

    #[Test]
    public function theGameIsHiddenUntilTheDraftIsDone(): void
    {
        $this->assertTrue(Navigation::items('draft', $this->testDraft)['game']['hidden']);

        $this->testDraft->isDone = true;
        $this->assertFalse(Navigation::items('draft', $this->testDraft)['game']['hidden']);
        $this->assertFalse(Navigation::items('draft', $this->testDraft)['components']['hidden']);
    }

    #[Test]
    public function phonesHaveRoomForEverything(): void
    {
        $this->testDraft->isDone = true;
        foreach ([Navigation::items('draft', $this->testDraft), Navigation::items('setup')] as $items) {
            $this->assertLessThanOrEqual(4, count(array_filter($items, fn (array $i) => $i['place'] == Navigation::BAR)));
            foreach (array_keys($items) as $id) {
                $this->assertStringContainsString('<svg', Navigation::icon($id));
            }
        }
    }
}