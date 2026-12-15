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
use pocketmine\math\Vector3;
use pocketmine\network\mcpe\protocol\DataPacket;
use pocketmine\network\mcpe\protocol\LevelEventPacket;
use pocketmine\network\mcpe\protocol\types\LevelEvent;

/**
 * @implements BedrockTranslator<LevelEventPacket>
 */
final class LevelEventTranslator implements BedrockTranslator
{
	/** Bedrock reuses the projectile hit id for particles named by the data */
	private const PARTICLE_GENERIC_SPAWN = 2009;
	private const GAME_EVENT_START_RAINING = 1;
	private const GAME_EVENT_STOP_RAINING = 2;
	private const GAME_EVENT_RAIN_LEVEL = 7;
	private const GAME_EVENT_THUNDER_LEVEL = 8;
	private const WEATHER_MAX = 65535;
	private const MAX_PITCH_DATA = 256000;

	public function translate(GameSession $session, DataPacket $packet) : void
	{
		$event = $packet->eventId;
		$data = $packet->eventData;
		$position = $packet->position ?? $session->getMovement()->position;
		$effects = $session->getEdition()->getEffectMapper();

		if (($event & LevelEvent::ADD_PARTICLE_MASK) !== 0 || $event === self::PARTICLE_GENERIC_SPAWN) {
			$type = $event === self::PARTICLE_GENERIC_SPAWN ? $data : $event & ~LevelEvent::ADD_PARTICLE_MASK;
			$particle = $effects->levelEventParticle($type);
			if ($particle !== null) {
				$session->spawnParticle($particle, $position, $event === self::PARTICLE_GENERIC_SPAWN ? 0 : $data);
			}
			return;
		}

		switch ($event) {
			case LevelEvent::START_RAIN:
				$this->weather($session, self::GAME_EVENT_START_RAINING, self::GAME_EVENT_RAIN_LEVEL, $data / self::WEATHER_MAX);
				return;
			case LevelEvent::STOP_RAIN:
				$this->weather($session, self::GAME_EVENT_STOP_RAINING, self::GAME_EVENT_RAIN_LEVEL, 0.0);
				return;
			case LevelEvent::START_THUNDER:
				$this->weather($session, self::GAME_EVENT_START_RAINING, self::GAME_EVENT_THUNDER_LEVEL, $data / self::WEATHER_MAX);
				return;
			case LevelEvent::STOP_THUNDER:
				$this->weather($session, null, self::GAME_EVENT_THUNDER_LEVEL, 0.0);
				return;
		}

		$mapping = $effects->levelEvent($event);
		if ($mapping === null) {
			return;
		}
		if ($mapping[0] === 'sound') {
			[, $sound, $javaEvent, $javaData, $pitchFromData] = $mapping;
			// these sounds take their pitch from the data, the Java event plays them when there is none
			if ($javaEvent !== null && $data === 0) {
				$session->levelEvent($javaEvent, $position, $javaData ?? 0);
				return;
			}
			$pitch = $pitchFromData && $data > 0 && $data <= self::MAX_PITCH_DATA ? $data / 1000 : 1.0;
			$session->playSound($sound, $position, 1.0, $pitch);
		} elseif ($mapping[0] === 'event') {
			[, $javaEvent, $javaData] = $mapping;
			$session->levelEvent($javaEvent, $position, match ($event) {
				LevelEvent::PARTICLE_DESTROY, LevelEvent::PARTICLE_DESTROY_NO_SOUND => $session->toJavaBlockState($data),
				LevelEvent::PARTICLE_SHOOT => self::shootDirection($data),
				default => $javaData ?? $data,
			});
		} else {
			$session->spawnParticle($mapping[1], $position, $data, $event === LevelEvent::PARTICLE_CRITICAL_HIT ? $data : null);
		}
	}

	private function weather(GameSession $session, ?int $toggle, int $level, float $value) : void
	{
		if ($toggle !== null) {
			$session->sendPlay((new PacketWriter(JavaProtocol::PLAY_C_GAME_EVENT))->byte($toggle)->float(0));
		}
		$session->sendPlay((new PacketWriter(JavaProtocol::PLAY_C_GAME_EVENT))->byte($level)->float($value));
	}

	/**
	 * Bedrock gives a 3x3 grid cell, Java a direction ordinal.
	 */
	private static function shootDirection(int $data) : int
	{
		return match ($data % 9) {
			0, 3 => 4,
			4 => 1,
			5, 8 => 5,
			6, 7 => 3,
			default => 2,
		};
	}
}
