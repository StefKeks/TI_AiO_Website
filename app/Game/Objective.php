<?php

declare(strict_types=1);

namespace App\Game;

class Objective
{
    /** @var array<string, Objective> */
    private static array $all;

    public function __construct(
        public readonly string $id,
        public readonly string $name,
        public readonly string $requirement,
        /** 1 or 2, null for secret objectives */
        public readonly ?int $stage,
        /** The phase in which it's scored */
        public readonly string $phase,
    ) {
    }

    /** @return array<string, Objective> */
    public static function all(): array
    {
        if (! isset(self::$all)) {
            self::$all = [];
            $data = json_decode(file_get_contents('data/objectives.json'), true);
            foreach (['stage_1' => 1, 'stage_2' => 2, 'secret' => null] as $type => $stage) {
                foreach ($data[$type] as $id => $objective) {
                    self::$all[$id] = new self($id, $objective[0], $objective[1], $stage, $objective[2] ?? 'status');
                }
            }
        }

        return self::$all;
    }

    public static function find(string $id): self
    {
        return self::all()[$id] ?? throw GameException::invalid(t('Choose an objective'));
    }

    public function isSecret(): bool
    {
        return $this->stage == null;
    }

    public function points(): int
    {
        return $this->stage ?? 1;
    }

    /** For the page, in the language of the visitor */
    public function toArray(): array
    {
        return [
            'id' => $this->id,
            'name' => t($this->name),
            'requirement' => t($this->requirement),
            'stage' => $this->stage,
            'phase' => $this->phase,
            'points' => $this->points(),
        ];
    }
}