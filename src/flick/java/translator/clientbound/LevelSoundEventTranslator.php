<?php

/*
 * Flick, Java Edition support for AquaRelay
 * Copyright (C) 2026 xRookieFight
 *
 * This program is free software: you can redistribute it and/or modify
 * it under the terms of the GNU General Public License as published by
 * the Free Software Foundation, version 3.
 */

declare(strict_types=1);

namespace flick\java\translator\clientbound;

use flick\java\protocol\JavaProtocol;
use flick\java\protocol\PacketWriter;
use flick\java\session\GameSession;
use flick\java\translator\BedrockTranslator;
use pocketmine\network\mcpe\protocol\DataPacket;
use pocketmine\network\mcpe\protocol\LevelSoundEventPacket;
use function is_nan;
use function mt_getrandmax;
use function mt_rand;

/**
 * @implements BedrockTranslator<LevelSoundEventPacket>
 */
final class LevelSoundEventTranslator implements BedrockTranslator
{
	private const NO_DATA = -1;
	private const NO_ENTITY = ':';
	private const FLAG_SOURCE = 0x01;
	private const SOURCE_RECORDS = 2;
	private const BABY_PITCH = 0.5;
	/** Java hears a sound up to 16 blocks times its volume, this reaches everyone */
	private const GLOBAL_VOLUME = 2147483647.0;

	public function translate(GameSession $session, DataPacket $packet) : void
	{
		$sounds = $session->getEdition()->getSoundMapper();
		$position = $packet->position;
		$global = $packet->disableRelativeVolume || is_nan($position->x) || is_nan($position->y) || is_nan($position->z);
		if ($global) {
			$position = $session->getMovement()->position;
		}

		if ($packet->sound === 'record.null') {
			$session->sendPlay((new PacketWriter(JavaProtocol::PLAY_C_STOP_SOUND))->byte(self::FLAG_SOURCE)->varInt(self::SOURCE_RECORDS));
			return;
		}
		if ($packet->sound === 'note') {
			// data holds the instrument above the key, key 12 is the unshifted pitch
			$sound = $sounds->noteSound($packet->extraData >> 8);
			if ($sound !== null) {
				$session->playSound($sound, $position, $global ? self::GLOBAL_VOLUME : 1.0, 2 ** ((($packet->extraData & 0xff) - 12) / 12));
			}
			return;
		}

		$entity = $packet->entityType === self::NO_ENTITY ? '' : $packet->entityType;
		$block = $packet->extraData === self::NO_DATA ? null : $session->toBedrockRuntimeId($packet->extraData);
		$sound = $sounds->forEvent($packet->sound, $entity, $block);
		if ($sound === null) {
			return;
		}
		[$name, $minVolume, $maxVolume, $minPitch, $maxPitch] = $sound;
		$pitch = self::random($minPitch, $maxPitch) + ($packet->isBabyMob ? self::BABY_PITCH : 0.0);
		$session->playSound($name, $position, $global ? self::GLOBAL_VOLUME : self::random($minVolume, $maxVolume), $pitch);
	}

	private static function random(float $min, float $max) : float
	{
		return $min + ($max - $min) * mt_rand() / mt_getrandmax();
	}
}
