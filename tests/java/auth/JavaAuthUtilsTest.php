<?php

declare(strict_types=1);

namespace flick\tests\java\auth;

use flick\java\auth\JavaAuthUtils;
use PHPUnit\Framework\TestCase;

final class JavaAuthUtilsTest extends TestCase
{
	/**
	 * Known values from wiki.vg, the digest of just the name.
	 */
	public function testServerHash() : void
	{
		self::assertSame('4ed1f46bbe04bc756bcb17c0c7ce3e4632f06a48', JavaAuthUtils::serverHash('Notch', '', ''));
		self::assertSame('-7c9d5b0044c130109a5d7b5fb5c317c02b4e28c1', JavaAuthUtils::serverHash('jeb_', '', ''));
		self::assertSame('88e16a1019277b15d58faf0541e11910eb756f6', JavaAuthUtils::serverHash('simon', '', ''));
	}

	public function testOfflineUuidMatchesVanilla() : void
	{
		// what a vanilla offline server gives "Notch"
		self::assertSame('b50ad385-829d-3141-a216-7e7d7539ba7f', JavaAuthUtils::offlineUuid('Notch')->toString());
	}

	public function testKeyPairIsDer() : void
	{
		[, $der] = JavaAuthUtils::generateKeyPair();
		self::assertSame("\x30", $der[0]);
	}
}
