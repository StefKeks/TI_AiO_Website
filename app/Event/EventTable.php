<?php

declare(strict_types=1);

namespace App\Event;

class EventTable
{
    public function __construct(
        public readonly int $number,
        /** Set as soon as the table can start drafting */
        public ?string $draftId = null,
        public ?BanResult $banResult = null,
        /** @var array<string, array{accept: int, decline: int}> $galacticEventVotes by event id */
        public array $galacticEventVotes = [],
        /** Players can be moved to other tables until all of them are locked in */
        public bool $locked = true,
    ) {
    }

    public function isOpen(): bool
    {
        return $this->draftId != null;
    }

    /**
     * Events need more votes for than against, so a tie means that the event is declined
     *
     * @return array<string> event ids
     */
    public function acceptedGalacticEvents(): array
    {
        return array_keys(array_filter($this->galacticEventVotes, fn (array $v) => $v['accept'] > $v['decline']));
    }

    public function toArray(): array
    {
        return [
            'number' => $this->number,
            'draft' => $this->draftId,
            'bans' => $this->banResult?->toArray(),
            'galactic_event_votes' => $this->galacticEventVotes,
            'locked' => $this->locked,
        ];
    }

    public static function fromJson(array $data): self
    {
        return new self(
            $data['number'],
            $data['draft'],
            $data['bans'] != null ? BanResult::fromJson($data['bans']) : null,
            $data['galactic_event_votes'] ?? [],
            $data['locked'] ?? true,
        );
    }
}
