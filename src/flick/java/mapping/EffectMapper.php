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
 * Bedrock level events and particles to Java ones. A particle is its Java id, offsets, speed, count and arguments,
 * where block_data and color_data arguments come from the Bedrock event data.
 */
final class EffectMapper
{
	use LoadsMappings;

	private const FILE = 'effects.json';

	private function __construct(private array $data)
	{
	}

	/**
	 * @return list<mixed>|null ['sound', bedrock sound, java event or null, data or null, pitch from data],
	 *                          ['event', java event, data or null] or ['particle', particle]
	 */
	public function levelEvent(int $event) : ?array
	{
		return $this->data['level_events'][$event] ?? null;
	}

	/**
	 * @return array{int, float, float, float, float, int, list<array{string, int|float}>}|null
	 */
	public function levelEventParticle(int $type) : ?array
	{
		return $this->data['level_event_particles'][$type] ?? null;
	}

	/**
	 * @return array{int, float, float, float, float, int, list<array{string, int|float}>}|null
	 */
	public function particle(string $name) : ?array
	{
		return $this->data['particles'][$name] ?? null;
	}
}
