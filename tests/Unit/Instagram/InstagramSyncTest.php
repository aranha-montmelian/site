<?php

declare(strict_types=1);

namespace App\Tests\Unit\Instagram;

use App\Instagram\ImageResizer;
use App\Instagram\InstagramClient;
use App\Instagram\InstagramFeedStore;
use App\Instagram\InstagramSync;
use App\Sync\SyncFailed;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Clock\MockClock;
use Symfony\Component\Filesystem\Filesystem;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\JsonMockResponse;
use Symfony\Component\HttpClient\Response\MockResponse;
use Symfony\Contracts\HttpClient\ResponseInterface;

final class InstagramSyncTest extends TestCase
{
    private string $dir;
    private MockClock $clock;

    protected function setUp(): void
    {
        $this->dir = sys_get_temp_dir().'/aranha-sync-'.bin2hex(random_bytes(4));
        (new Filesystem())->mkdir($this->dir.'/data');
        $this->clock = new MockClock('2026-12-24 12:00:00');
    }

    protected function tearDown(): void
    {
        (new Filesystem())->remove($this->dir);
    }

    public function testNominalSyncStoresNinePostsAndImages(): void
    {
        $items = [];
        for ($i = 1; $i <= 10; ++$i) {
            $items[] = $this->item((string) $i, 'IMAGE');
        }

        $result = $this->sync($this->responder($items))->run('token');

        self::assertSame(9, $result->postCount);
        $feed = $this->store()->load();
        self::assertCount(9, $feed->posts);
        self::assertSame('1.jpg', $feed->posts[0]->image);
        self::assertCount(9, glob($this->dir.'/data/instagram/*.jpg') ?: []);
        [$width, $height] = getimagesize($this->dir.'/data/instagram/1.jpg') ?: [0, 0];
        self::assertSame([640, 640], [$width, $height]);
    }

    public function testVideoUsesThumbnailAndCarouselUsesCover(): void
    {
        $requested = [];
        $video = $this->item('v', 'VIDEO') + ['thumbnail_url' => 'https://scontent.cdninstagram.com/thumb-v.jpg'];
        $video['media_url'] = 'https://scontent.cdninstagram.com/video.mp4';
        $carousel = $this->item('c', 'CAROUSEL_ALBUM');

        $this->sync($this->responder([$video, $carousel], $requested))->run('token');

        $feed = $this->store()->load();
        self::assertTrue($feed->posts[0]->isVideo);
        self::assertFalse($feed->posts[1]->isVideo);
        self::assertContains('https://scontent.cdninstagram.com/thumb-v.jpg', $requested);
        self::assertNotContains('https://scontent.cdninstagram.com/video.mp4', $requested);
        self::assertContains('https://scontent.cdninstagram.com/c.jpg', $requested);
    }

    public function testApiErrorLeavesPreviousFeedUntouched(): void
    {
        $this->sync($this->responder([$this->item('1', 'IMAGE')]))->run('token');
        $before = (string) file_get_contents($this->dir.'/data/instagram.json');

        $client = new MockHttpClient(new JsonMockResponse(['error' => ['code' => 190, 'message' => 'expired']], ['http_code' => 400]));

        try {
            $this->sync($client)->run('token');
            self::fail('Une erreur était attendue.');
        } catch (SyncFailed $e) {
            self::assertStringContainsString('refaire l\'autorisation Instagram', $e->getMessage());
        }

        self::assertSame($before, file_get_contents($this->dir.'/data/instagram.json'));
        self::assertFileExists($this->dir.'/data/instagram/1.jpg');
    }

    public function testBrokenImageLeavesPreviousFeedUntouched(): void
    {
        $this->sync($this->responder([$this->item('1', 'IMAGE')]))->run('token');
        $before = (string) file_get_contents($this->dir.'/data/instagram.json');

        $client = new MockHttpClient(function (string $method, string $url): ResponseInterface {
            return str_contains($url, '/me/media')
                ? new JsonMockResponse(['data' => [$this->item('2', 'IMAGE')]])
                : new MockResponse('', ['http_code' => 404]);
        });

        try {
            $this->sync($client)->run('token');
            self::fail('Une erreur était attendue.');
        } catch (SyncFailed) {
        }

        self::assertSame($before, file_get_contents($this->dir.'/data/instagram.json'));
        self::assertFileExists($this->dir.'/data/instagram/1.jpg');
        self::assertFileDoesNotExist($this->dir.'/data/instagram/2.jpg');
    }

    public function testImageOutsideInstagramCdnIsNeverDownloaded(): void
    {
        $item = $this->item('1', 'IMAGE');
        $item['media_url'] = 'https://attacker.example/1.jpg';
        $requested = [];

        try {
            $this->sync($this->responder([$item], $requested))->run('token');
            self::fail('Une erreur était attendue.');
        } catch (SyncFailed $e) {
            self::assertStringContainsString('adresse inattendue', $e->getMessage());
        }

        self::assertSame([], $requested);
        self::assertFileDoesNotExist($this->dir.'/data/instagram.json');
    }

    public function testOversizedImageIsAbortedWhileDownloading(): void
    {
        $client = new MockHttpClient(function (string $method, string $url): ResponseInterface {
            return str_contains($url, '/me/media')
                ? new JsonMockResponse(['data' => [$this->item('1', 'IMAGE')]])
                : new MockResponse(str_repeat('x', 16_000_000));
        });

        $this->expectException(SyncFailed::class);
        $this->expectExceptionMessage('anormalement lourde');

        $this->sync($client)->run('token');
    }

    public function testUnreadableFeedFileIsRepairedByTheNextSync(): void
    {
        (new Filesystem())->dumpFile($this->dir.'/data/instagram.json', "<<<<<<< HEAD\n{}\n>>>>>>> origin/main\n");
        self::assertSame([], $this->store()->load()->posts);

        $this->sync($this->responder([$this->item('1', 'IMAGE')]))->run('token');

        self::assertCount(1, $this->store()->load()->posts);
    }

    public function testRenewedTokenFileIsPrivate(): void
    {
        $output = $this->dir.'/token';
        $this->sync($this->responder([$this->item('1', 'IMAGE')]))->run('token', $output);

        self::assertSame(0600, fileperms($output) & 0777);
    }

    public function testEmptyTokenIsRejectedWithoutTouchingFiles(): void
    {
        $this->expectException(SyncFailed::class);
        $this->expectExceptionMessage('INSTAGRAM_TOKEN');

        try {
            $this->sync(new MockHttpClient())->run('  ');
        } finally {
            self::assertFileDoesNotExist($this->dir.'/data/instagram.json');
        }
    }

    public function testTokenIsRenewedWeeklyIntoTheOutputFile(): void
    {
        $output = $this->dir.'/new-token';
        $responder = $this->responder([$this->item('1', 'IMAGE')]);

        $first = $this->sync($responder)->run('token', $output);
        self::assertTrue($first->tokenRefreshed);
        self::assertSame('renewed-token', file_get_contents($output));
        self::assertSame(0600, fileperms($output) & 0777);
        unlink($output);

        $this->clock->modify('+3 days');
        self::assertFalse($this->sync($responder)->run('token', $output)->tokenRefreshed);
        self::assertFileDoesNotExist($output);

        $this->clock->modify('+5 days');
        self::assertTrue($this->sync($responder)->run('token', $output)->tokenRefreshed);
    }

    public function testTokenIsNeverRenewedWithoutOutputFile(): void
    {
        self::assertFalse($this->sync($this->responder([$this->item('1', 'IMAGE')]))->run('token')->tokenRefreshed);
        self::assertNull($this->store()->load()->tokenRefreshedAt);
    }

    /**
     * @return array<string, string>
     */
    private function item(string $id, string $type): array
    {
        return [
            'id' => $id,
            'media_type' => $type,
            'media_url' => 'https://scontent.cdninstagram.com/'.$id.'.jpg',
            'permalink' => 'https://www.instagram.com/p/'.$id.'/',
            'timestamp' => '2026-12-0'.(\strlen($id) % 9 + 1).'T10:00:00+0000',
            'caption' => 'Publication '.$id,
        ];
    }

    /**
     * @param list<array<string, string>> $items
     * @param list<string>                $requested
     */
    private function responder(array $items, array &$requested = []): MockHttpClient
    {
        $jpeg = $this->jpeg();

        return new MockHttpClient(function (string $method, string $url) use ($items, $jpeg, &$requested): ResponseInterface {
            if (str_contains($url, '/me/media')) {
                return new JsonMockResponse(['data' => $items]);
            }
            if (str_contains($url, '/refresh_access_token')) {
                return new JsonMockResponse(['access_token' => 'renewed-token', 'token_type' => 'bearer', 'expires_in' => 5183944]);
            }
            $requested[] = $url;

            return new MockResponse($jpeg);
        });
    }

    private function jpeg(): string
    {
        $image = imagecreatetruecolor(1080, 1350);
        self::assertNotFalse($image);
        ob_start();
        imagejpeg($image);

        return (string) ob_get_clean();
    }

    private function store(): InstagramFeedStore
    {
        return new InstagramFeedStore($this->dir.'/data');
    }

    private function sync(MockHttpClient $http): InstagramSync
    {
        return new InstagramSync(new InstagramClient($http), $this->store(), new ImageResizer(), $http, $this->clock);
    }
}
