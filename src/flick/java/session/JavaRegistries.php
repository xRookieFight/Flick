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

namespace flick\java\session;

use flick\java\protocol\JavaProtocol;
use flick\java\protocol\PacketWriter;
use pocketmine\nbt\BigEndianNbtSerializer;
use pocketmine\nbt\tag\CompoundTag;
use pocketmine\nbt\tag\IntArrayTag;
use function array_flip;
use function array_keys;
use function array_search;
use function count;
use function file_get_contents;
use function in_array;
use function zlib_decode;

/**
 * The registry data and tags the client needs during configuration. Built once, every player gets the same packets.
 */
final class JavaRegistries
{
	/** Registries the client can do without, same choice as ViaBedrock. */
	private const SKIPPED = [
		'minecraft:dialog',
		'minecraft:test_instance',
		'minecraft:chat_type',
		'minecraft:test_environment',
	];

	public const DIMENSIONS = ['minecraft:overworld', 'minecraft:the_nether', 'minecraft:the_end'];

	/** @var string[] */
	private array $packets = [];
	/** @var array<string, int> */
	private array $biomeIds;
	/** @var array<string, int> */
	private array $dimensionTypeIds;

	public function __construct(string $resourcePath)
	{
		$serializer = new BigEndianNbtSerializer();
		$registries = $serializer->read(self::readGzip($resourcePath . '/registries.nbt'))->mustGetCompoundTag();
		$tags = $serializer->read(self::readGzip($resourcePath . '/tags.nbt'))->mustGetCompoundTag();

		$this->packets[] = (new PacketWriter(JavaProtocol::CONFIG_C_UPDATE_ENABLED_FEATURES))->stringArray(['minecraft:vanilla'])->getData();

		$dimensionTypes = $registries->getCompoundTag('minecraft:dimension_type');
		$dimensionTypes?->removeTag('minecraft:overworld_caves');

		foreach ($registries->getValue() as $key => $registry) {
			if (!$registry instanceof CompoundTag || in_array($key, self::SKIPPED, true)) {
				continue;
			}
			$writer = (new PacketWriter(JavaProtocol::CONFIG_C_REGISTRY_DATA))->string($key)->varInt($registry->count());
			foreach ($registry->getValue() as $entry => $data) {
				$writer->string($entry)->bool(true)->nbt($data);
			}
			$this->packets[] = $writer->getData();
		}

		$this->biomeIds = array_flip(array_keys($registries->getCompoundTag('minecraft:worldgen/biome')?->getValue() ?? []));
		$this->dimensionTypeIds = array_flip(array_keys($dimensionTypes?->getValue() ?? []));

		$writer = (new PacketWriter(JavaProtocol::CONFIG_C_UPDATE_TAGS))->varInt($tags->count());
		foreach ($tags->getValue() as $registry => $registryTags) {
			if (!$registryTags instanceof CompoundTag) {
				continue;
			}
			$writer->string($registry)->varInt($registryTags->count());
			foreach ($registryTags->getValue() as $name => $ids) {
				$writer->string($name)->varIntArray($ids instanceof IntArrayTag ? $ids->getValue() : []);
			}
		}
		$this->packets[] = $writer->getData();
	}

	private static function readGzip(string $path) : string
	{
		$data = @file_get_contents($path);
		$decoded = $data !== false ? @zlib_decode($data) : false;
		if ($decoded === false) {
			throw new \RuntimeException("Failed to read $path");
		}

		return $decoded;
	}

	/**
	 * Everything between login and the end of configuration, in order.
	 *
	 * @return string[]
	 */
	public function getConfigurationPackets() : array
	{
		return $this->packets;
	}

	/**
	 * Index of a biome in the registry we sent, which is what chunks refer to.
	 */
	public function getBiomeId(string $name) : int
	{
		return $this->biomeIds[$name] ?? $this->biomeIds['minecraft:plains'] ?? 0;
	}

	public function getBiomeCount() : int
	{
		return count($this->biomeIds);
	}

	public function getDimensionTypeId(string $name) : int
	{
		return $this->dimensionTypeIds[$name] ?? 0;
	}

	public static function getDimensionIndex(string $name) : int
	{
		$index = array_search($name, self::DIMENSIONS, true);

		return $index === false ? 0 : $index;
	}
}
