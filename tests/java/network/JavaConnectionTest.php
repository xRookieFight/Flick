<?php

declare(strict_types=1);

namespace flick\tests\java\network;

use flick\java\network\Cfb8Cipher;
use flick\java\network\JavaConnection;
use flick\java\protocol\PacketReader;
use flick\java\protocol\PacketWriter;
use flick\java\protocol\VarInt;
use PHPUnit\Framework\TestCase;

final class JavaConnectionTest extends TestCase
{
	/** @var \Socket[] */
	private array $sockets = [];

	protected function tearDown() : void
	{
		foreach ($this->sockets as $socket) {
			socket_close($socket);
		}
	}

	private function connection() : JavaConnection
	{
		$socket = socket_create(AF_INET, SOCK_STREAM, SOL_TCP);
		self::assertNotFalse($socket);
		$this->sockets[] = $socket;

		return new JavaConnection($socket, 1);
	}

	public function testVarIntRoundTrip() : void
	{
		foreach ([0, 1, 127, 128, 255, 25565, 2097151, 2147483647, -1, -2147483648] as $value) {
			$offset = 0;
			self::assertSame($value, VarInt::read(VarInt::write($value), $offset));
		}
		self::assertSame("\xff\xff\xff\xff\x0f", VarInt::write(-1));
		foreach ([0, 1, 300, PHP_INT_MAX, -1, PHP_INT_MIN] as $value) {
			$offset = 0;
			self::assertSame($value, VarInt::readLong(VarInt::writeLong($value), $offset));
		}
	}

	public function testSplitFramesAreJoined() : void
	{
		$connection = $this->connection();
		$wire = VarInt::write(3) . "abc" . VarInt::write(2) . "de";

		self::assertSame([], $connection->receive(substr($wire, 0, 2)));
		self::assertSame(['abc'], $connection->receive(substr($wire, 2, 4)));
		self::assertSame(['de'], $connection->receive(substr($wire, 6)));
	}

	public function testCompressedRoundTrip() : void
	{
		$sender = $this->connection();
		$receiver = $this->connection();
		$sender->setCompressionThreshold(64);
		$receiver->setCompressionThreshold(64);

		$small = 'tiny';
		$big = str_repeat('compress me ', 100);
		$sender->queue($small);
		$sender->queue($big);

		self::assertSame([$small, $big], $receiver->receive($sender->getOutput()));
	}

	public function testEncryptedRoundTripAcrossChunks() : void
	{
		$key = random_bytes(16);
		$sender = $this->connection();
		$receiver = $this->connection();
		$sender->enableEncryption($key);
		$receiver->enableEncryption($key);

		$packets = [str_repeat('x', 1000), 'y', random_bytes(5000)];
		foreach ($packets as $packet) {
			$sender->queue($packet);
		}
		$wire = $sender->getOutput();

		$received = [];
		foreach (str_split($wire, 333) as $chunk) {
			array_push($received, ...$receiver->receive($chunk));
		}
		self::assertSame($packets, $received);
	}

	public function testCipherMatchesOneShotEncryption() : void
	{
		$key = random_bytes(16);
		$data = random_bytes(100);
		$cipher = new Cfb8Cipher($key);
		$streamed = $cipher->encrypt(substr($data, 0, 37)) . $cipher->encrypt(substr($data, 37));

		self::assertSame(openssl_encrypt($data, 'aes-128-cfb8', $key, OPENSSL_RAW_DATA, $key), $streamed);
	}

	public function testOversizedFrameIsRejected() : void
	{
		$this->expectException(\flick\java\protocol\PacketDecodeException::class);
		$this->connection()->receive(VarInt::write(JavaConnection::MAX_FRAME_SIZE + 1));
	}

	public function testWriterAndReaderAgree() : void
	{
		$writer = (new PacketWriter(0x2c))
			->varInt(-5)->varLong(1 << 40)->bool(true)->short(-2)->int(-7)->long(-9)->float(1.5)->double(-2.25)
			->string('héllo')->position(-30000000, -64, 29999999);
		$reader = new PacketReader($writer->getData());

		self::assertSame(0x2c, $reader->varInt());
		self::assertSame(-5, $reader->varInt());
		self::assertSame(1 << 40, $reader->varLong());
		self::assertTrue($reader->bool());
		self::assertSame(-2, $reader->short());
		self::assertSame(-7, $reader->int());
		self::assertSame(-9, $reader->long());
		self::assertSame(1.5, $reader->float());
		self::assertSame(-2.25, $reader->double());
		self::assertSame('héllo', $reader->string());
		self::assertSame([-30000000, -64, 29999999], $reader->position());
		self::assertSame(0, $reader->remaining());
	}
}
