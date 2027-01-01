<?php

declare(strict_types=1);

namespace App\Tests\Unit;

use App\Content\ContentRepository;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

final class KernelBootTest extends KernelTestCase
{
    public function testTestsNeverReadTheRealContent(): void
    {
        self::bootKernel();
        $content = self::getContainer()->get(ContentRepository::class);

        self::assertSame(\dirname(__DIR__, 2).'/var/test/content/media/accueil.jpg', $content->mediaPath('/media/accueil.jpg'));
    }
}
