<?php

declare(strict_types=1);

namespace App\Http\RequestHandlers;

use App\Draft\Commands\ClaimPlayer;
use App\Draft\Commands\UnclaimPlayer;
use App\Draft\Exceptions\DraftRepositoryException;
use App\Draft\Exceptions\InvalidClaimException;
use App\Draft\PlayerId;
use App\Http\ChangesDrafts;
use App\Http\ErrorResponse;
use App\Http\HttpResponse;

class HandleClaimOrUnclaimPlayerRequest extends DraftRequestHandler implements ChangesDrafts
{
    public function handle(): HttpResponse
    {
        try {
            $draft = $this->loadDraftByUrlId('draft');

            if ($draft == null) {
                return $this->error('Draft not found', 404);
            }

            $playerId = PlayerId::fromString($this->request->get('player'));
            $unclaim = $this->request->get('unclaim') == 1;

            $player = $draft->playerById($playerId);

            if ($unclaim) {
                // whoever claims the name of an admin gets their rights, so not everyone can release it
                if (($draft->secrets->hasPassword($playerId) || $draft->secrets->isTableAdmin($playerId))
                    && ! $draft->secrets->checkPlayerSecret($playerId, $this->request->get('secret'))
                    && ! $draft->secrets->checkTableAdminSecret($this->request->get('admin'))
                ) {
                    return $this->error('You are not allowed to do this.', 403);
                }
                dispatch(new UnclaimPlayer($draft, $playerId));
            } else {
                $password = $this->request->get('password');
                $secret = dispatch(new ClaimPlayer($draft, $playerId, is_string($password) ? $password : null));
            }

            return $this->json([
                'draft' => $draft->toArray(),
                'player' => $playerId->value,
                'success' => true,
                'secret' => $unclaim ? null : $secret,
            ]);

        } catch (InvalidClaimException $e) {
            return $this->error($e->getMessage(), $e->getCode() ?: 400);
        } catch (DraftRepositoryException $e) {
            return new ErrorResponse('Draft not found', 404);
        }
    }
}