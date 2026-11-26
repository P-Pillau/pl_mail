<?php

declare(strict_types=1);

namespace App\Tests\Service\Imap;

use App\Domain\Helper\MessageParser;
use App\Entity\Mail\Message;
use App\Service\Imap\MessageSyncer;
use App\Tests\Support\Mail\SeedsMarkerFixtures;
use DateTimeImmutable;
use Doctrine\DBAL\Connection;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

/**
 * What a message is dated by when its own headers do not say.
 *
 * Dated by the import, a draft saved without a Date years ago sorted above the
 * mail that arrived today. The server knows when it stored the message.
 */
final class MessageWithoutDateTest extends KernelTestCase
{
    use SeedsMarkerFixtures;

    private const string UNDATED = "From: a@example.test\r\nSubject: Old\r\nMessage-ID: <old@example.test>\r\n\r\nHello.\r\n";

    private Connection $connection;

    protected function setUp(): void
    {
        self::bootKernel();

        $container        = static::getContainer();
        $this->em         = $container->get(EntityManagerInterface::class);
        $this->connection = $container->get(Connection::class);

        $this->connection->beginTransaction();

        $this->user    = $this->seedUser();
        $this->account = $this->seedAccount();
    }

    protected function tearDown(): void
    {
        if (true === $this->connection->isTransactionActive()) {
            $this->connection->rollBack();
        }

        parent::tearDown();
    }

    public function testItIsDatedByWhenTheServerStoredIt(): void
    {
        $message = $this->build(self::UNDATED, new DateTimeImmutable('2016-05-30 18:34:10 +0200'));

        self::assertSame('2016-05-30 16:34:10 UTC', $message->receivedAt?->format('Y-m-d H:i:s T'));
        self::assertSame('2016-05-30 16:34:10 UTC', $message->sentAt?->format('Y-m-d H:i:s T'));
    }

    public function testADateHeaderStillWins(): void
    {
        $message = $this->build(
            "Date: Mon, 05 May 2014 10:00:00 +0000\r\n" . self::UNDATED,
            new DateTimeImmutable('2016-05-30 16:34:10 UTC'),
        );

        self::assertSame('2014-05-05 10:00:00', $message->receivedAt?->format('Y-m-d H:i:s'));
    }

    /** POP3 has no such date, and an IMAP server may answer without one. */
    public function testWithNeitherItIsDatedByTheImport(): void
    {
        $before  = time();
        $message = $this->build(self::UNDATED, null);

        self::assertGreaterThanOrEqual($before, $message->receivedAt?->getTimestamp());
    }

    private function build(string $raw, ?DateTimeImmutable $storedAt): Message
    {
        return static::getContainer()->get(MessageSyncer::class)->buildFromParsed(
            MessageParser::parse($raw)->withEnvelope(1, [], $storedAt),
            $this->account,
            null,
        );
    }
}
