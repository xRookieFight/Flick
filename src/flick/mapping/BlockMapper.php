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

namespace flick\mapping;

final class BlockMapper
{
	use LoadsMappings;

	private const FILE = 'blocks.json';

	private array $byHash;
	private array $byRuntimeId;
	private array $hashes;
	private int $javaAir;
	private int $fallback;
	private string $bedrockVersion;

	private function __construct(array $data)
	{
		$this->byHash = array_column($data['states'], 1, 0);
		$this->byRuntimeId = array_column($data['states'], 1);
		$this->hashes = array_column($data['states'], 0);
		$this->javaAir = $data['java_air'];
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

	public function getJavaAir() : int
	{
		return $this->javaAir;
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
