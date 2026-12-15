<?php

declare(strict_types=1);

namespace App\Event;

use App\Testing\TestCase;
use PHPUnit\Framework\Attributes\Test;

class BanTallyTest extends TestCase
{
    #[Test]
    public function itBansTheFactionsWithTheMostVotes(): void
    {
        $result = (new BanTally([
            ['A', 'B', 'X', 'Y'],
            ['A', 'B', 'X', 'Y'],
            ['A', 'C', 'X', 'Y'],
        ], 2))->result();

        $this->assertSame(['A', 'B'], $result->banned);
        $this->assertNull($result->decidedBy);
        $this->assertSame([], $result->tied);
    }

    #[Test]
    public function itIgnoresTiesThatDontMatter(): void
    {
        $result = (new BanTally([['A', 'B', 'X', 'Y'], ['B', 'A', 'X', 'Y']], 2))->result();

        $this->assertEqualsCanonicalizing(['A', 'B'], $result->banned);
        $this->assertNull($result->decidedBy);
    }

    #[Test]
    public function itSettlesTiesWithBackupVotes(): void
    {
        $result = (new BanTally([
            ['A', 'X', 'Y'],
            ['B', 'A', 'Y'],
        ], 1))->result();

        $this->assertSame(['A'], $result->banned);
        $this->assertEqualsCanonicalizing(['A', 'B'], $result->tied);
        $this->assertSame(BanResult::DECIDED_BY_BACKUP, $result->decidedBy);
    }

    #[Test]
    public function backupVotesNeverBeatBanVotes(): void
    {
        $result = (new BanTally([
            ['A', 'B', 'C'],
            ['A', 'B', 'C'],
            ['D', 'B', 'C'],
        ], 1))->result();

        $this->assertSame(['A'], $result->banned);
        $this->assertNull($result->decidedBy);
    }

    #[Test]
    public function itSettlesTiesWithRankingIfBackupsAreEqual(): void
    {
        $result = (new BanTally([
            ['A', 'B', 'X'],
            ['B', 'X', 'A'],
        ], 1))->result();

        // both have one vote and one backup, but A puts B in second place, while B puts A last
        $this->assertSame(['B'], $result->banned);
        $this->assertSame(BanResult::DECIDED_BY_RANKING, $result->decidedBy);
    }

    #[Test]
    public function itDrawsRandomlyIfThereIsNoOtherWay(): void
    {
        $banned = [];
        for ($i = 0; $i < 100; $i++) {
            // the global seed should have no influence on the draw
            mt_srand(1);
            $result = (new BanTally([['A', 'X', 'Y'], ['B', 'X', 'Y']], 1))->result();
            $this->assertSame(BanResult::DECIDED_BY_RANDOM, $result->decidedBy);
            $banned[$result->banned[0]] = true;
        }

        ksort($banned);
        $this->assertSame(['A', 'B'], array_keys($banned));
    }

    #[Test]
    public function itCanDivideTiedFactionsOverTables(): void
    {
        $results = (new BanTally([
            ['A', 'B', 'X', 'Y'],
            ['A', 'C', 'X', 'Y'],
        ], 2))->splitResults(3);

        $this->assertCount(3, $results);
        foreach ($results as $result) {
            $this->assertCount(2, $result->banned);
            $this->assertSame('A', $result->banned[0]);
            $this->assertSame(BanResult::DECIDED_BY_SPLIT, $result->decidedBy);
        }
        $this->assertEqualsCanonicalizing(['B', 'C'], [$results[0]->banned[1], $results[1]->banned[1]]);
        $this->assertSame($results[0]->banned, $results[2]->banned);
    }

    #[Test]
    public function itGivesAllTablesTheSameBansIfThereIsNothingToDivide(): void
    {
        $results = (new BanTally([['A', 'X', 'Y'], ['A', 'X', 'Y']], 1))->splitResults(2);

        $this->assertSame(['A'], $results[0]->banned);
        $this->assertSame(['A'], $results[1]->banned);
    }

    #[Test]
    public function itCanUseBackupVotesBeforeDividing(): void
    {
        $results = (new BanTally([
            ['A', 'X', 'Y'],
            ['B', 'A', 'Y'],
        ], 1))->splitResults(2, true);

        foreach ($results as $result) {
            $this->assertSame(['A'], $result->banned);
            $this->assertSame(BanResult::DECIDED_BY_BACKUP, $result->decidedBy);
        }
    }

    #[Test]
    public function itDividesWhatIsStillTiedAfterBackupVotes(): void
    {
        // A, B, C and D have one vote each, A also has a backup vote
        $results = (new BanTally([
            ['A', 'B', 'X', 'Y'],
            ['C', 'D', 'A', 'Y'],
        ], 2))->splitResults(3, true);

        $second = [];
        foreach ($results as $result) {
            $this->assertCount(2, $result->banned);
            $this->assertSame('A', $result->banned[0]);
            $this->assertEqualsCanonicalizing(['A', 'B', 'C', 'D'], $result->tied);
            $this->assertSame(BanResult::DECIDED_BY_BACKUP_AND_SPLIT, $result->decidedBy);
            $second[] = $result->banned[1];
        }
        $this->assertEqualsCanonicalizing(['B', 'C', 'D'], $second);
    }

    #[Test]
    public function itBansNothingWithoutVotes(): void
    {
        $tally = new BanTally([], 2);

        $this->assertSame([], $tally->result()->banned);
        $this->assertSame([], $tally->splitResults(2)[1]->banned);
    }
}
