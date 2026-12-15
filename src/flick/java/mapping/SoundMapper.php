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

namespace flick\java\mapping;

/**
 * Bedrock sound names to Java sound events, and level sound events to the sound they play for an entity or block.
 */
final class SoundMapper
{
	use LoadsMappings;

	private const FILE = 'sounds.json';

	/** @var array<string, array{string, int}> */
	private array $sounds;
	/** @var array<string, array<string, array{string, float, float, float, float}>> */
	private array $events;
	/** @var list<string> */
	private array $notes;
	/** @var list<string> */
	private array $blockSoundTypes;
	/** @var list<int> by block runtime id */
	private array $blockSounds;

	private function __construct(array $data)
	{
		$this->sounds = $data['sounds'];
		$this->events = $data['events'];
		$this->notes = $data['notes'];
		$this->blockSoundTypes = $data['block_sound_types'];
		$this->blockSounds = $data['block_sounds'];
	}

	/**
	 * @return array{string, int}|null the Java sound event and its sound source
	 */
	public function toJava(string $bedrockSound) : ?array
	{
		return $this->sounds[$bedrockSound] ?? null;
	}

	/**
	 * Entity sounds win over block sounds, which win over the generic one.
	 *
	 * @return array{string, float, float, float, float}|null the Bedrock sound with its volume and pitch ranges
	 */
	public function forEvent(string $event, string $entityType, ?int $blockRuntimeId) : ?array
	{
		$variants = $this->events[$event] ?? null;
		if ($variants === null) {
			return null;
		}
		if ($entityType !== '' && isset($variants['entity:' . $entityType])) {
			return $variants['entity:' . $entityType];
		}
		if ($blockRuntimeId !== null) {
			$type = $this->blockSoundTypes[$this->blockSounds[$blockRuntimeId] ?? -1] ?? 'stone';
			$sound = $variants['block:' . $type] ?? $variants['block:stone'] ?? null;
			if ($sound !== null) {
				return $sound;
			}
		}
		return $variants[''] ?? null;
	}

	public function noteSound(int $instrument) : ?string
	{
		return $this->notes[$instrument] ?? null;
	}
}
