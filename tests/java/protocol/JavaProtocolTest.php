<?php

declare(strict_types=1);

namespace flick\tests\java\protocol;

use flick\java\protocol\JavaProtocol;
use PHPUnit\Framework\TestCase;

/**
 * The fixture is the packet order of ViaVersion's 26.1 and 1.21.9 configuration enums, which is the id order.
 */
final class JavaProtocolTest extends TestCase
{
	public function testIdsMatchTheFixture() : void
	{
		$fixture = json_decode((string) file_get_contents(__DIR__ . '/../fixtures/packet_ids_26_2.json'), true, flags: JSON_THROW_ON_ERROR);
		$prefixes = [
			'PLAY_C_' => 'play_clientbound',
			'PLAY_S_' => 'play_serverbound',
			'CONFIG_C_' => 'config_clientbound',
			'CONFIG_S_' => 'config_serverbound',
		];
		$aliases = ['CONFIG_C_FINISH' => 'FINISH_CONFIGURATION', 'CONFIG_S_FINISH' => 'FINISH_CONFIGURATION'];

		$checked = 0;
		foreach ((new \ReflectionClass(JavaProtocol::class))->getConstants() as $name => $value) {
			foreach ($prefixes as $prefix => $list) {
				if (!str_starts_with($name, $prefix)) {
					continue;
				}
				$packet = $aliases[$name] ?? substr($name, strlen($prefix));
				$index = array_search($packet, $fixture[$list], true);
				self::assertNotFalse($index, "$name has no packet $packet in $list");
				self::assertSame($index, $value, "$name has the wrong id");
				++$checked;
			}
		}
		self::assertGreaterThan(80, $checked);
	}
}
