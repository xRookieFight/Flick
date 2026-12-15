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

final class BlockMapper
{
	use LoadsMappings;

	private const FILE = 'blocks.json';

	private array $byHash;
	private array $byRuntimeId;
	private array $hashes;
	private ?array $runtimeIds = null;
	private int $javaAir;
	private int $javaStateCount;
	/** @var array<int, true> */
	private array $airStates;
	/** @var array<int, true> */
	private array $fluids;
	/** @var array<int, true> */
	private array $motionBlocking;
	private int $fallback;
	private string $bedrockVersion;

	private function __construct(array $data)
	{
		$this->byHash = array_column($data['states'], 1, 0);
		$this->byRuntimeId = array_column($data['states'], 1);
		$this->hashes = array_column($data['states'], 0);
		$this->javaAir = $data['java_air'];
		$this->javaStateCount = $data['java_state_count'];
		$this->airStates = array_fill_keys($data['java_air_states'], true);
		$this->fluids = self::expandRanges($data['java_fluids']);
		$this->motionBlocking = self::expandRanges($data['java_motion_blocking']);
		$this->fallback = $data['fallback'];
		$this->bedrockVersion = $data['bedrock_version'];
	}

	public function toJavaByHash(int $hash) : int
	{
		return $this->byHash[$hash < 0 ? $hash + 0x100000000 : $hash] ?? $this->fallback;
	}

	public function toJavaByRuntimeId(int $runtimeId) : int
	{
		return $this->byRuntimeId[$runtimeId] ?? $this->fallback;
	}

	public function hashOfRuntimeId(int $runtimeId) : ?int
	{
		return $this->hashes[$runtimeId] ?? null;
	}

	public function runtimeIdOfHash(int $hash) : ?int
	{
		$this->runtimeIds ??= array_flip($this->hashes);
		return $this->runtimeIds[$hash < 0 ? $hash + 0x100000000 : $hash] ?? null;
	}

	public function getJavaAir() : int
	{
		return $this->javaAir;
	}

	public function getJavaStateCount() : int
	{
		return $this->javaStateCount;
	}

	public function isAir(int $javaState) : bool
	{
		return isset($this->airStates[$javaState]);
	}

	/**
	 * Water, lava and waterlogged states, Java counts these per chunk section.
	 */
	public function hasFluid(int $javaState) : bool
	{
		return isset($this->fluids[$javaState]);
	}

	public function isMotionBlocking(int $javaState) : bool
	{
		return isset($this->motionBlocking[$javaState]);
	}

	private static function expandRanges(array $ranges) : array
	{
		$ids = [];
		foreach ($ranges as [$first, $last]) {
			for ($id = $first; $id <= $last; ++$id) {
				$ids[$id] = true;
			}
		}

		return $ids;
	}

	public function getFallback() : int
	{
		return $this->fallback;
	}

	public function getBedrockVersion() : string
	{
		return $this->bedrockVersion;
	}
}
