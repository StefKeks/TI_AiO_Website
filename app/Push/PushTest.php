<?php

declare(strict_types=1);

namespace App\Push;

use App\Draft\Pick;
use App\Draft\PickCategory;
use App\Draft\PlayerId;
use App\Http\RequestHandlers\HandlePushRequest;
use App\Testing\RequestHandlerTestCase;
use App\Testing\UsesTestDraft;
use PHPUnit\Framework\Attributes\After;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;

class PushTest extends RequestHandlerTestCase
{
    use UsesTestDraft;

    protected string $requestHandlerClass = HandlePushRequest::class;

    private const ENDPOINT = 'https://fcm.googleapis.com/fcm/send/abc';
    // the example in appendix A of RFC 8291
    private const BROWSER_PUBLIC = 'BCVxsr7N_eNgVRqvHtD0zTZsEc6-VV-JvLexhqUzORcxaOzi6-AYWXvTBHm4bjyPjs7Vd8pZGH6SRpkNtoIAiw4';
    private const BROWSER_PRIVATE = 'q1dXpw3UpT5VOmu_cf_v6ih07Aems3njxI-JWgLcM94';
    private const BROWSER_SECRET = 'BTBZMqHH6r4Tts7J_aSIgg';

    #[After]
    protected function forgetDevices(): void
    {
        (new PushRepository())->delete($this->testDraft->id);
    }

    private static function device(string $endpoint = self::ENDPOINT): PushSubscription
    {
        return PushSubscription::fromText($endpoint, self::BROWSER_PUBLIC, self::BROWSER_SECRET);
    }

    /** Skips the test on computers where OpenSSL can't create keys, for example Windows without openssl.cnf */
    private function newKey(): EcKey
    {
        try {
            return EcKey::generate();
        } catch (PushException $e) {
            $this->markTestSkipped($e->getMessage());
        }
    }

    private function claim(PlayerId $player): string
    {
        $secret = $this->testDraft->secrets->generateSecretForPlayer($player);
        app()->repository->save($this->testDraft);

        return $secret;
    }

    #[Test]
    public function itEncryptsLikeTheExampleInTheStandard(): void
    {
        $key = new EcKey(
            Base64Url::decode('BP4z9KsN6nGRTbVYI_c7VJSPQTBtkgcy27mlmlMoZIIgDll6e3vCYLocInmYWAmS6TlzAC8wEqKK6PBru3jl7A8'),
            Base64Url::decode('yfWPiYE-n46HLnH0KqZOF1fJJU3MYrct3AELtAQ-oRw'),
        );

        $encrypted = PushMessage::encrypt(
            'When I grow up, I want to be a watermelon',
            self::device(),
            $key,
            Base64Url::decode('DGv6ra1nlYgDCS1FRnbzlw'),
        );

        $this->assertSame(
            'DGv6ra1nlYgDCS1FRnbzlwAAEABBBP4z9KsN6nGRTbVYI_c7VJSPQTBtkgcy27mlmlMoZIIgDll6e3vCYLocInmYWAmS6TlzAC8wEqKK6PBru3jl7A_yl95bQpu6cVPTpK4Mqgkf1CXztLVBSt2Ks3oZwbuwXPXLWyouBWLVWGNWQexSgSxsj_Qulcy4a-fN',
            Base64Url::encode($encrypted),
        );
    }

    #[Test]
    public function itUsesAnotherKeyForEveryMessage(): void
    {
        $this->newKey();

        $this->assertNotSame(PushMessage::encrypt('hi', self::device()), PushMessage::encrypt('hi', self::device()));
    }

    #[Test]
    public function itWorksOutTheSameSecretOnBothSides(): void
    {
        // some numbers start with zeros, which are easily lost
        for ($i = 0; $i < 300; $i++) {
            [$a, $b] = [$this->newKey(), $this->newKey()];
            $this->assertSame(bin2hex($a->sharedSecret($b->public)), bin2hex($b->sharedSecret($a->public)));
        }
    }

    #[Test]
    public function itProvesWhoIsSending(): void
    {
        $key = $this->newKey();

        for ($i = 0; $i < 300; $i++) {
            $headers = PushSender::headers(self::device(), $key, 1_800_000_000 + $i);
            $authorization = array_find($headers, fn (string $h) => str_starts_with($h, 'Authorization: '));
            $this->assertSame(1, preg_match('/^Authorization: vapid t=([\w-]+)\.([\w-]+)\.([\w-]+), k=([\w-]+)$/', $authorization, $parts));

            $this->assertSame(['typ' => 'JWT', 'alg' => 'ES256'], json_decode(Base64Url::decode($parts[1]), true));
            $this->assertSame([
                'aud' => 'https://fcm.googleapis.com',
                'exp' => 1_800_000_000 + $i + 43200,
                'sub' => url(''),
            ], json_decode(Base64Url::decode($parts[2]), true));
            $this->assertSame($key->public, Base64Url::decode($parts[4]));
            $this->assertTrue($this->isValid("$parts[1].$parts[2]", Base64Url::decode($parts[3]), $key->public));
        }
    }

    private function isValid(string $text, string $signature, string $publicKey): bool
    {
        $this->assertSame(64, strlen($signature));
        $number = function (string $bytes): string {
            $bytes = ltrim($bytes, "\0");
            $bytes = ord($bytes[0]) > 127 ? "\0" . $bytes : $bytes;

            return "\x02" . chr(strlen($bytes)) . $bytes;
        };
        $numbers = $number(substr($signature, 0, 32)) . $number(substr($signature, 32));
        $pem = "-----BEGIN PUBLIC KEY-----\n"
            . base64_encode(hex2bin('3059301306072a8648ce3d020106082a8648ce3d030107034200') . $publicKey)
            . "\n-----END PUBLIC KEY-----\n";

        return openssl_verify($text, "\x30" . chr(strlen($numbers)) . $numbers, $pem, OPENSSL_ALGO_SHA256) === 1;
    }

    #[Test]
    public function itKeepsTheSameKeyForTheWebsite(): void
    {
        $this->newKey();
        $path = env('STORAGE_PATH') . '/push_keys.json';
        @unlink($path);

        $first = PushKeys::publicKey();

        $this->assertSame(65, strlen(Base64Url::decode((string) $first)));
        $this->assertSame($first, PushKeys::publicKey());
        $this->assertSame($first, Base64Url::encode(PushKeys::load()->public));
        unlink($path);
    }

    /** @return iterable<array{string}> */
    public static function addressesOfOthers(): iterable
    {
        yield 'another website' => ['https://example.com/fcm.googleapis.com'];
        yield 'looks similar' => ['https://evil-fcm.googleapis.com.example.com/x'];
        yield 'ends the same' => ['https://notfcm.googleapis.com/x'];
        yield 'this server' => ['https://localhost/x'];
        yield 'inside the network' => ['https://192.168.0.1/x'];
        yield 'not encrypted' => ['http://fcm.googleapis.com/x'];
        yield 'file' => ['file:///etc/passwd'];
        yield 'port' => ['https://fcm.googleapis.com:8080/x'];
        yield 'user' => ['https://fcm.googleapis.com@example.com/x'];
        yield 'line break' => ["https://fcm.googleapis.com/x\r\nHost: example.com"];
        yield 'backslash' => ['https://example.com\\@fcm.googleapis.com/x y'];
        yield 'too long' => ['https://fcm.googleapis.com/' . str_repeat('x', 1000)];
        yield 'empty' => [''];
    }

    #[Test]
    #[DataProvider('addressesOfOthers')]
    public function itOnlySendsToPushServices(string $endpoint): void
    {
        $this->expectException(PushException::class);
        self::device($endpoint);
    }

    #[Test]
    public function itKnowsTheServicesOfAllBrowsers(): void
    {
        foreach ([
            'https://fcm.googleapis.com/wp/abc:def',
            'https://updates.push.services.mozilla.com/wpush/v2/abc',
            'https://web.push.apple.com/QABC',
            'https://wns2-par02p.notify.windows.com/w/?token=BQYAAABC%2bd',
        ] as $endpoint) {
            $this->assertSame($endpoint, self::device($endpoint)->endpoint);
        }
    }

    #[Test]
    public function itRemembersTheDevicesOfAPlayer(): void
    {
        [$a, $b] = array_map(fn ($p) => $p->id, array_slice(array_values($this->testDraft->players), 0, 2));
        $secret = $this->claim($a);
        $this->claim($b);

        $response = $this->handleRequest(postParameters: [
            'id' => $this->testDraft->id, 'secret' => $secret,
            'endpoint' => self::ENDPOINT, 'key' => self::BROWSER_PUBLIC, 'auth' => self::BROWSER_SECRET,
        ]);
        $this->assertResponseOk($response);

        $devices = new PushRepository();
        $this->assertEquals([self::device()], $devices->devicesOf($this->testDraft->id, $a, $this->testDraft->secrets));
        $this->assertSame([], $devices->devicesOf($this->testDraft->id, $b, $this->testDraft->secrets));
        $this->assertStringNotContainsString($secret, file_get_contents(env('STORAGE_PATH') . '/push_' . $this->testDraft->id . '.json'));

        // someone else gets this name
        $this->testDraft->secrets->generateSecretForPlayer($a);
        $this->assertSame([], $devices->devicesOf($this->testDraft->id, $a, $this->testDraft->secrets));
    }

    #[Test]
    public function itForgetsADevice(): void
    {
        $id = array_values($this->testDraft->players)[0]->id;
        $secret = $this->claim($id);
        $devices = new PushRepository();
        $devices->add($this->testDraft->id, $secret, self::device());
        $devices->add($this->testDraft->id, $secret, self::device(self::ENDPOINT . '2'));

        $response = $this->handleRequest(postParameters: [
            'id' => $this->testDraft->id, 'secret' => $secret, 'endpoint' => self::ENDPOINT, 'remove' => '1',
        ]);

        $this->assertResponseOk($response);
        $this->assertEquals([self::device(self::ENDPOINT . '2')], $devices->devicesOf($this->testDraft->id, $id, $this->testDraft->secrets));
    }

    #[Test]
    public function itOnlyKeepsTheLatestDevices(): void
    {
        $id = array_values($this->testDraft->players)[0]->id;
        $secret = $this->claim($id);
        $devices = new PushRepository();
        foreach ([1, 2, 3, 4, 5, 6, 7, 7] as $number) {
            $devices->add($this->testDraft->id, $secret, self::device(self::ENDPOINT . $number));
        }

        $this->assertSame(
            array_map(fn (int $n) => self::ENDPOINT . $n, [3, 4, 5, 6, 7]),
            array_map(fn (PushSubscription $s) => $s->endpoint, $devices->devicesOf($this->testDraft->id, $id, $this->testDraft->secrets)),
        );
    }

    #[Test]
    public function itRefusesStrangersAndBrokenData(): void
    {
        $secret = $this->claim(array_values($this->testDraft->players)[0]->id);
        $device = ['id' => $this->testDraft->id, 'endpoint' => self::ENDPOINT, 'key' => self::BROWSER_PUBLIC, 'auth' => self::BROWSER_SECRET];

        $this->assertForbidden($this->handleRequest(postParameters: $device));
        $this->assertForbidden($this->handleRequest(postParameters: [...$device, 'secret' => 'wrong']));
        $this->assertForbidden($this->handleRequest(postParameters: [...$device, 'secret' => [$secret]]));
        $this->assertResponseCode(400, $this->handleRequest(postParameters: [...$device, 'secret' => $secret, 'endpoint' => 'https://example.com']));
        $this->assertResponseCode(400, $this->handleRequest(postParameters: [...$device, 'secret' => $secret, 'key' => 'abc']));
        $this->assertResponseCode(400, $this->handleRequest(postParameters: [...$device, 'secret' => $secret, 'auth' => '%%%']));
        $this->assertResponseNotFound($this->handleRequest(postParameters: [...$device, 'id' => 'nope', 'secret' => $secret]));
        $this->assertFileDoesNotExist(env('STORAGE_PATH') . '/push_' . $this->testDraft->id . '.json');
    }

    #[Test]
    public function itTellsWhoeverIsNext(): void
    {
        $sender = new class () extends PushSender {
            /** @var array<array{array<PushSubscription>, array}> */
            public array $sent = [];

            public function send(array $devices, array $message): array
            {
                if (! empty($devices)) {
                    $this->sent[] = [$devices, $message];
                }

                return $devices;
            }
        };
        $draft = $this->testDraft;
        $devices = new PushRepository();
        foreach ($draft->players as $p) {
            $devices->add($draft->id, $draft->secrets->generateSecretForPlayer($p->id), self::device(self::ENDPOINT . $p->id->value));
        }
        $notifier = new TurnNotifier($draft, $devices, $sender);
        $before = $draft->currentPlayerId->value;

        $notifier->draftChanged($before);
        $this->assertSame([], $sender->sent, 'nothing has changed');

        (new \App\Draft\Commands\PlayerPick($draft, new Pick($draft->currentPlayerId, PickCategory::POSITION, '0')))->handle();
        $notifier->draftChanged($before);

        $this->assertCount(1, $sender->sent);
        [$to, $message] = $sender->sent[0];
        $this->assertSame([self::ENDPOINT . $draft->currentPlayerId->value], array_map(fn (PushSubscription $s) => $s->endpoint, $to));
        $this->assertSame('It\'s your turn!', $message['title']);
        $this->assertStringEndsWith(': pick a faction or a slice or a position', $message['body']);
        $this->assertSame(url('d/' . $draft->id), $message['url']);

        // the push service said that it doesn't exist anymore
        $this->assertSame([], $devices->devicesOf($draft->id, $draft->currentPlayerId, $draft->secrets));
    }

    #[Test]
    public function itIsConfigured(): void
    {
        $this->assertIsConfiguredAsHandlerForRoute('/api/push');
    }
}