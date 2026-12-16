<?php

declare(strict_types=1);

namespace App\Http\RequestHandlers;

use App\Http\ChangesDrafts;
use App\Http\HttpResponse;
use App\TwilightImperium\Keleres;

/** The player of the Council Keleres (or an admin) chooses whose home system they use */
class HandleKeleresHomeRequest extends DraftRequestHandler implements ChangesDrafts
{
    public function handle(): HttpResponse
    {
        $draft = $this->loadDraftByUrlId();
        if ($draft == null) {
            return $this->error('Draft not found', 404);
        }

        $player = $draft->keleresPlayer();
        if ($player == null || ! $draft->everyoneHasAFaction()) {
            return $this->error('The home system can be chosen as soon as everyone has a faction.', 400);
        }

        if (! $draft->secrets->checkTableAdminSecret($this->request->get('admin'))
            && ! $draft->secrets->checkPlayerSecret($player->id, $this->request->get('secret'))) {
            return $this->error('You are not allowed to do this.', 403);
        }

        $home = $this->request->get('home');
        $played = array_map(fn ($p) => (string) $p->pickedFaction, $draft->players);
        if (! in_array($home, Keleres::homes($played), true)) {
            return $this->error('Choose the home system of a faction that nobody plays: Mentak, Xxcha or Argent.', 400);
        }

        $draft->keleresHome = $home;
        app()->repository->save($draft);

        return $this->json(['draft' => $draft->toArray(), 'success' => true]);
    }
}