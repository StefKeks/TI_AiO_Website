<?php

declare(strict_types=1);

namespace App\Http\RequestHandlers;

use App\Draft\Commands\GenerateDraft;
use App\Draft\Draft;
use App\Http\HtmlResponse;
use App\Http\HttpRequest;
use App\Http\HttpResponse;
use App\Testing\Factories\DraftSettingsFactory;
use App\Testing\TestCase;
use App\TwilightImperium\Edition;
use App\TwilightImperium\Faction;
use PHPUnit\Framework\Attributes\After;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;

class HandleViewRulesRequestTest extends TestCase
{
    private ?Draft $draft = null;

    #[After]
    protected function deleteDraft(): void
    {
        if ($this->draft != null) {
            app()->repository->delete($this->draft->id);
        }
    }

    /** @param array<string, string> $parameters */
    private function view(array $parameters): HttpResponse
    {
        return (new HandleViewRulesRequest(new HttpRequest($parameters, [], [])))->handle();
    }

    #[Test]
    public function everythingIsShownWithoutADraft(): void
    {
        foreach ([[], ['draft' => 'removed_long_ago']] as $parameters) {
            $response = $this->view($parameters);

            $this->assertSame(200, $response->code);
            $this->assertStringContainsString('class="rules-overview"', $response->getBody());
            $this->assertStringNotContainsString('in this draft', $response->getBody());
        }
    }

    /** @return iterable<string, array{array<Edition>}> */
    public static function editions(): iterable
    {
        yield 'base game' => [[Edition::BASE_GAME]];
        yield 'Prophecy of Kings' => [[Edition::BASE_GAME, Edition::PROPHECY_OF_KINGS]];
        yield 'everything' => [[Edition::BASE_GAME, Edition::PROPHECY_OF_KINGS, Edition::THUNDERS_EDGE]];
    }

    /** @param array<Edition> $editions */
    #[Test]
    #[DataProvider('editions')]
    public function aRunningDraftShowsItsOwnFactionsFirst(array $editions): void
    {
        $this->draft = (new GenerateDraft(DraftSettingsFactory::make([
            'numberOfPlayers' => 4,
            'numberOfSlices' => 4,
            'numberOfFactions' => 6,
            'tileSets' => $editions,
            'factionSets' => $editions,
            'includeCouncilKeleresFaction' => false,
            'customFactions' => [],
            // the base game doesn't have any
            'minimumLegendaryPlanets' => 0,
        ])))->handle();
        app()->repository->save($this->draft);

        $body = $this->view(['draft' => $this->draft->id])->getBody();
        $this->assertSame(! in_array(Edition::PROPHECY_OF_KINGS, $editions), str_contains($body, 'hide-pok'));
        $this->assertSame(! in_array(Edition::THUNDERS_EDGE, $editions), str_contains($body, 'hide-te'));

        // once for everything about the factions, once for their technologies
        $lists = array_slice(explode('Factions in this draft', $body), 1);
        $this->assertCount(2, $lists);
        foreach ($lists as $list) {
            preg_match_all('/<h4>(.*)<\/h4>/', explode('<h3>', $list)[0], $names);
            $this->assertEqualsCanonicalizing(
                array_map(fn (Faction $f) => htmlspecialchars($f->name), $this->draft->factionPool),
                $names[1],
            );
        }
    }

    #[Test]
    public function aBrokenPageDoesntShowHalfOfIt(): void
    {
        $template = (string) tempnam(sys_get_temp_dir(), 'ti4');
        file_put_contents($template, 'half of the page<?php throw new \LogicException("oops");');
        $level = ob_get_level();

        try {
            HtmlResponse::renderTemplate($template, []);
            $this->fail('The template throws an exception');
        } catch (\LogicException) {
            $this->assertSame($level, ob_get_level());
            $this->expectOutputString('');
        } finally {
            unlink($template);
        }
    }
}
