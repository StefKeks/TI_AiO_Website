<?php

declare(strict_types=1);

namespace App\Http\RequestHandlers;

use App\Http\HttpResponse;
use App\Push\PushException;
use App\Push\PushKeys;
use App\Push\PushRepository;
use App\Push\PushSubscription;

/**
 * Turns the notifications of a device on or off.
 */
class HandlePushRequest extends DraftRequestHandler
{
    public function handle(): HttpResponse
    {
        $draft = $this->loadDraftByUrlId();
        if ($draft == null) {
            return $this->error('Draft not found', 404);
        }

        $secret = $this->text('secret');
        if ($secret == '' || $draft->secrets->playerIdBySecret($secret) == null) {
            return $this->error('Claim your name first', 403);
        }
        if (! PushKeys::isSupported()) {
            return $this->error('This server can\'t send notifications', 501);
        }

        $devices = new PushRepository();

        try {
            if ($this->text('remove') == '1') {
                $devices->remove($draft->id, $this->text('endpoint'));
            } else {
                $devices->add($draft->id, $secret, PushSubscription::fromText(
                    $this->text('endpoint'),
                    $this->text('key'),
                    $this->text('auth'),
                ));
            }
        } catch (PushException $e) {
            return $this->error($e->getMessage(), 400);
        }

        return $this->json(['success' => true]);
    }

    private function text(string $key): string
    {
        $value = $this->request->get($key, '');

        return is_string($value) ? $value : '';
    }
}