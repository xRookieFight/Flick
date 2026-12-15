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

use pocketmine\nbt\BigEndianNbtSerializer;
use pocketmine\nbt\LittleEndianNbtSerializer;
use pocketmine\nbt\tag\CompoundTag;
use pocketmine\nbt\TreeRoot;

function readJson(string $path) : array
{
	return json_decode(file_get_contents($path), true, flags: JSON_THROW_ON_ERROR);
}

function readNbt(string $path) : CompoundTag
{
	return (new BigEndianNbtSerializer())->read(gzdecode(file_get_contents($path)))->mustGetCompoundTag();
}

function writeJson(string $path, array $table) : void
{
	$json = json_encode($table, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES);
	if (file_put_contents($path, $json) !== strlen($json)) {
		throw new RuntimeException("Could not write $path");
	}
}

function report(string $table, int $mapped, int $total) : void
{
	printf("%s: %d mapped, %d unmapped\n", $table, $mapped, $total - $mapped);
}

function parseState(string $state) : array
{
	$parts = explode('[', $state, 2);
	$name = strtolower($parts[0]);
	$properties = [];
	if (isset($parts[1]) && $parts[1] !== ']') {
		foreach (explode(',', rtrim($parts[1], ']')) as $pair) {
			[$key, $value] = explode('=', $pair, 2);
			$properties[$key] = $value;
		}
	}
	return [str_contains($name, ':') ? $name : "minecraft:$name", $properties];
}

function stateKey(string $name, array $properties) : string
{
	if (!$properties) {
		return $name;
	}
	ksort($properties, SORT_STRING);
	$pairs = [];
	foreach ($properties as $key => $value) {
		$pairs[] = "$key=$value";
	}
	return $name . '[' . implode(',', $pairs) . ']';
}

function readPalette(string $path) : array
{
	$serializer = new LittleEndianNbtSerializer();
	$palette = [];
	$nameHashes = [];
	$networkIds = [];
	foreach (readNbt($path)->getListTag('blocks', CompoundTag::class) as $block) {
		$name = $block->getString('name');
		$nameHashes[$name] ??= hash('fnv164', $name);
		$tags = $block->getCompoundTag('states')->getValue();
		ksort($tags, SORT_STRING);
		$states = CompoundTag::create();
		$properties = [];
		foreach ($tags as $key => $tag) {
			$states->setTag($key, $tag);
			$properties[$key] = (string) $tag->getValue();
		}
		$clean = CompoundTag::create()->setString('name', $name)->setTag('states', $states);
		$hash = hexdec(hash('fnv1a32', $serializer->write(new TreeRoot($clean))));
		if (isset($networkIds[$hash])) {
			$hash = ($hash + 1) & 0xffffffff;
		}
		if (isset($networkIds[$hash]) || $hash !== ($block->getInt('network_id') & 0xffffffff)) {
			throw new RuntimeException('Invalid network hash for ' . stateKey($name, $properties));
		}
		$networkIds[$hash] = true;
		$palette[$name][$hash] = $properties;
	}

	// Fixed width hex sorts unsigned, and states with the same name keep their original order.
	uksort($palette, static fn(string $a, string $b) => strcmp($nameHashes[$a], $nameHashes[$b]));
	return $palette;
}

function javaState(string $name, array $properties, array $mappings) : ?string
{
	$exact = $mappings[stateKey($name, $properties)] ?? null;
	if ($exact !== null) {
		return $exact;
	}

	// Bedrock added these properties after the ViaBedrock palette was exported.
	$extra = [];
	foreach ($properties as $key => $value) {
		if ($key === 'minecraft:corner') {
			$extra['shape'] = $value === 'none' ? 'straight' : $value;
		} elseif (str_starts_with($key, 'minecraft:connection_')) {
			$extra[substr($key, strlen('minecraft:connection_'))] = $value === '1' ? 'true' : 'false';
		} elseif ($name === 'minecraft:redstone_wire' && $key !== 'redstone_signal') {
			$extra[substr($key, strlen('redstone_'))] = $value;
		} elseif ($key === 'locked' || $key === 'bottom') {
			$extra[$key] = $value === '1' ? 'true' : 'false';
		} else {
			continue;
		}
		unset($properties[$key]);
	}

	$base = $mappings[stateKey($name, $properties)] ?? null;
	if ($base === null) {
		return null;
	}
	[$target, $values] = parseState($base);
	return stateKey($target, $extra + $values);
}

function generateBlocks(string $data, array $palette, array $javaStates, string $version) : array
{
	$java = [];
	foreach ($javaStates as $id => $state) {
		$java[stateKey(...parseState($state))] = $id;
	}
	$mappings = [];
	$known = [];
	foreach (readJson("$data/custom/blockstate_mappings.json") as $source => $target) {
		[$name, $properties] = parseState($source);
		$known[$name] = true;
		$key = stateKey(...parseState($target));
		if (!isset($java[$key])) {
			throw new RuntimeException("Unknown Java state $key");
		}
		$mappings[stateKey($name, $properties)] = $key;
	}

	$states = [];
	$fallback = $java['minecraft:stone'];
	$mapped = 0;
	foreach ($palette as $name => $variants) {
		foreach ($variants as $hash => $properties) {
			$target = javaState($name, $properties, $mappings);
			$id = $target === null ? null : ($java[$target] ?? throw new RuntimeException("Unknown Java state $target"));
			if ($id !== null) {
				++$mapped;
			}
			$states[] = [$hash, $id ?? $fallback];
		}
	}

	report('Block states', $mapped, count($states));
	$new = array_keys(array_diff_key($palette, $known));
	sort($new);
	printf("New Bedrock %s blocks without mappings (%d):\n%s\n", $version, count($new), implode("\n", $new));
	$fluids = [];
	foreach (readJson("$data/custom/pre_waterlogged_blockstates.json") as $state) {
		$fluids[] = $java[stateKey(...parseState($state))] ?? throw new RuntimeException("Unknown Java state $state");
	}
	foreach ($javaStates as $id => $state) {
		[$name, $properties] = parseState($state);
		if ($name === 'minecraft:lava' || ($properties['waterlogged'] ?? null) === 'true') {
			$fluids[] = $id;
		}
	}
	$motionBlocking = readNbt("$data/java/heightmap_blockstates.nbt")->getIntArray('motion_blocking');

	return [
		'bedrock_version' => $version,
		'java_version' => '26.2',
		'java_air' => $java['minecraft:air'],
		'java_state_count' => count($javaStates),
		'java_air_states' => [$java['minecraft:air'], $java['minecraft:cave_air'], $java['minecraft:void_air']],
		'fallback' => $fallback,
		'java_fluids' => toRanges($fluids),
		'java_motion_blocking' => toRanges($motionBlocking),
		'states' => $states
	];
}

/**
 * Packs state ids into [first, last] runs, these sets are mostly contiguous.
 */
function toRanges(array $ids) : array
{
	$ids = array_values(array_unique($ids));
	sort($ids);
	$ranges = [];
	foreach ($ids as $id) {
		$last = count($ranges) - 1;
		if ($last >= 0 && $ranges[$last][1] === $id - 1) {
			$ranges[$last][1] = $id;
		} else {
			$ranges[] = [$id, $id];
		}
	}
	return $ranges;
}

function javaIds(array $names) : array
{
	$ids = [];
	foreach ($names as $id => $name) {
		$ids["minecraft:$name"] = $id;
	}
	return $ids;
}

function reverseItems(string $bedrock, array $javaItems, array $meta, array $blocks) : array
{
	$serializer = new LittleEndianNbtSerializer();
	$creative = [];
	foreach (readJson("$bedrock/creative_items.json")['items'] as $item) {
		$name = $item['id'];
		$hash = null;
		if (isset($item['block_state_b64'])) {
			$tag = $serializer->read(base64_decode($item['block_state_b64']))->mustGetCompoundTag();
			$hash = $tag->getInt('network_id') & 0xffffffff;
		}
		$creative[$name][$hash ?? ($item['damage'] ?? 0)] = true;
	}

	$reverse = [];
	$priorities = [];
	foreach (['block' => $blocks, 'meta' => $meta] as $type => $table) {
		foreach ($table as $name => $variants) {
			foreach ($variants as $key => $id) {
				if ($id === null || ($key === '' && array_key_exists(0, $variants))) {
					continue;
				}
				$damage = $type === 'meta' ? (int) $key : 0;
				$hash = $type === 'block' ? $key : null;
				$priority = [isset($creative[$name][$hash ?? $damage]), $name === 'minecraft:' . $javaItems[$id], -$damage];
				if (!isset($priorities[$id]) || $priority > $priorities[$id]) {
					$priorities[$id] = $priority;
					$reverse[$id] = ['name' => $name, 'meta' => $damage, 'block_hash' => $hash];
				}
			}
		}
	}
	ksort($reverse);
	report('Reverse items', count($reverse), count($javaItems));
	return $reverse;
}

function generateItems(string $data, string $bedrock, array $palette, array $javaItems) : array
{
	$java = javaIds($javaItems);
	$definitions = readJson("$data/custom/item_mappings.json");
	$items = readJson("$bedrock/item_palette.json")['items'];
	$meta = [];
	$blocks = [];
	foreach ($items as $item) {
		$name = $item['name'];
		$definition = $definitions[$name] ?? [];
		foreach ($definition['meta'] ?? [] as $damage => $mapping) {
			$meta[$name][$damage] = $java[$mapping['java_id']] ?? throw new RuntimeException("Unknown Java item for $name");
		}
		foreach ($definition['block'] ?? [] as $state => $mapping) {
			[$block, $required] = parseState($state);
			$id = $java[$mapping['java_id']] ?? throw new RuntimeException("Unknown Java item for $name");
			foreach ($palette[$block] ?? [] as $hash => $properties) {
				if (!array_diff_assoc($required, $properties)) {
					$blocks[$name][$hash] = $id;
				}
			}
		}
	}

	foreach (glob("$data/../item_upgrade_schema/*.json") as $path) {
		foreach (readJson($path)['remappedMetas'] ?? [] as $name => $upgrades) {
			if (!isset($meta[$name])) {
				continue;
			}
			foreach ($upgrades as $damage => $target) {
				// ViaBedrock only resolves upgraded metas that point to block items.
				$variants = $blocks[$target] ?? [];
				$meta[$name][$damage] = $variants[array_key_first($variants)] ?? null;
			}
		}
	}

	report('Item names', count($meta) + count($blocks), count($items));
	$entries = array_merge(...array_map('array_values', array_values($meta)));
	report('Item meta entries', count(array_filter($entries, 'is_int')), count($entries));
	printf("Block item hashes: %d\n", array_sum(array_map('count', $blocks)));
	$reverse = reverseItems($bedrock, $javaItems, $meta, $blocks);
	return compact('meta', 'blocks', 'reverse');
}

function generateEntities(string $data, string $bedrock, array $javaEntities) : array
{
	$java = javaIds($javaEntities);
	$mappings = readJson("$data/custom/entity_mappings.json");
	$entities = [];
	foreach (readNbt("$bedrock/entity_identifiers.nbt")->getListTag('idlist', CompoundTag::class) as $entity) {
		$name = $entity->getString('id');
		$target = $mappings[$name] ?? null;
		$entities[$name] = $target === null ? null : ($java[$target] ?? throw new RuntimeException("Unknown Java entity $target"));
	}
	ksort($entities);
	report('Entities', count(array_filter($entities, 'is_int')), count($entities));
	return $entities;
}

function generateBiomes(string $data, string $bedrock) : array
{
	$registry = readNbt("$data/java/registries.nbt")->getCompoundTag('minecraft:worldgen/biome');
	$biomes = [];
	$mapped = 0;
	foreach (readJson("$bedrock/biome_id_map.json") as $name => $id) {
		// ViaBedrock builds a custom registry. Flick needs the vanilla Java keys.
		$target = match ($name) {
			'bamboo_jungle_hills' => 'bamboo_jungle',
			'birch_forest_hills' => 'birch_forest',
			'birch_forest_hills_mutated', 'birch_forest_mutated' => 'old_growth_birch_forest',
			'cold_beach' => 'snowy_beach',
			'cold_taiga', 'cold_taiga_hills', 'cold_taiga_mutated' => 'snowy_taiga',
			'deep_warm_ocean' => 'warm_ocean',
			'desert_hills', 'desert_mutated' => 'desert',
			'extreme_hills', 'extreme_hills_edge' => 'windswept_hills',
			'extreme_hills_mutated', 'extreme_hills_plus_trees_mutated' => 'windswept_gravelly_hills',
			'extreme_hills_plus_trees' => 'windswept_forest',
			'forest_hills' => 'forest',
			'hell' => 'nether_wastes',
			'ice_mountains', 'ice_plains' => 'snowy_plains',
			'ice_plains_spikes' => 'ice_spikes',
			'jungle_edge', 'jungle_edge_mutated' => 'sparse_jungle',
			'jungle_hills', 'jungle_mutated' => 'jungle',
			'legacy_frozen_ocean' => 'frozen_ocean',
			'mega_taiga', 'mega_taiga_hills' => 'old_growth_pine_taiga',
			'mesa', 'mesa_plateau', 'mesa_plateau_mutated' => 'badlands',
			'mesa_bryce' => 'eroded_badlands',
			'mesa_plateau_stone', 'mesa_plateau_stone_mutated' => 'wooded_badlands',
			'mushroom_island', 'mushroom_island_shore' => 'mushroom_fields',
			'redwood_taiga_hills_mutated', 'redwood_taiga_mutated' => 'old_growth_spruce_taiga',
			'roofed_forest', 'roofed_forest_mutated' => 'dark_forest',
			'savanna_mutated', 'savanna_plateau_mutated' => 'windswept_savanna',
			'soulsand_valley' => 'soul_sand_valley',
			'stone_beach' => 'stony_shore',
			'swampland', 'swampland_mutated' => 'swamp',
			'taiga_hills', 'taiga_mutated' => 'taiga',
			default => $name
		};
		if ($registry->getTag("minecraft:$target") !== null) {
			$biomes[$id] = "minecraft:$target";
			++$mapped;
		} else {
			$biomes[$id] = 'minecraft:plains';
		}
	}
	ksort($biomes);
	report('Biomes', $mapped, count($biomes));
	return $biomes;
}

function soundRange(mixed $value) : array
{
	return is_array($value) ? [(float) $value[0], (float) $value[1]] : [(float) ($value ?? 1), (float) ($value ?? 1)];
}

function generateSounds(string $data, array $palette) : array
{
	// order of the Java SoundSource enum
	$sources = ['MASTER', 'MUSIC', 'RECORDS', 'WEATHER', 'BLOCKS', 'HOSTILE', 'NEUTRAL', 'PLAYERS', 'AMBIENT', 'VOICE', 'UI'];
	$categories = readJson("$data/custom/sound_category_mappings.json");
	$bedrockSounds = readJson("$data/bedrock/sounds.json");
	$sounds = [];
	foreach (readJson("$data/custom/sound_mappings.json") as $bedrock => $java) {
		$source = array_search($categories[$bedrockSounds[$bedrock] ?? ''] ?? 'MASTER', $sources, true);
		$sounds[$bedrock] = [$java, $source === false ? 0 : $source];
	}
	report('Sounds', count($sounds), count($bedrockSounds));

	$events = [];
	foreach (readJson("$data/bedrock/level_sound_event_mappings.json") as $event => $variants) {
		foreach ($variants ?? [] as $key => $sound) {
			if (isset($sounds[$sound['sound']])) {
				$events[$event][$key] = [$sound['sound'], ...soundRange($sound['volume'] ?? null), ...soundRange($sound['pitch'] ?? null)];
			}
		}
	}

	$blockSounds = readJson("$data/bedrock/block_sounds.json");
	$types = array_values(array_unique($blockSounds));
	sort($types);
	$typeIds = array_flip($types);
	$stone = $typeIds['stone'];
	$blocks = [];
	foreach ($palette as $name => $variants) {
		$type = $typeIds[$blockSounds[$name] ?? 'stone'] ?? $stone;
		foreach ($variants as $_) {
			$blocks[] = $type;
		}
	}

	return [
		'sounds' => $sounds,
		'events' => $events,
		'notes' => array_values(readJson("$data/custom/note_block_instrument_mappings.json")),
		'block_sound_types' => $types,
		'block_sounds' => $blocks,
	];
}

function readEnum(string $path) : array
{
	preg_match_all('/^\s+(\w+)\((-?(?:0x[0-9a-fA-F]+|\d+))\)/m', file_get_contents($path), $matches, PREG_SET_ORDER);
	$values = [];
	foreach ($matches as [, $name, $value]) {
		$values[$name] = intval($value, 0);
	}
	return $values;
}

function particle(mixed $mapping, array $particles, array $javaStates) : ?array
{
	if (is_string($mapping)) {
		$mapping = ['particle' => $mapping];
	}
	if (!is_array($mapping)) {
		return null;
	}
	$id = array_search(substr($mapping['particle'], strlen('minecraft:')), $particles, true);
	if ($id === false) {
		throw new RuntimeException("Unknown Java particle {$mapping['particle']}");
	}
	$arguments = [];
	foreach ($mapping['arguments'] ?? [] as $argument) {
		$arguments[] = match ($argument['type']) {
			'block_state' => ['var_int', $javaStates[stateKey(...parseState($argument['value']))] ?? throw new RuntimeException("Unknown Java state {$argument['value']}")],
			'var_int', 'int', 'float', 'double' => [$argument['type'], $argument['value']],
			default => null,
		};
		if (end($arguments) === null) {
			return null;
		}
	}
	return [$id, (float) ($mapping['offset_x'] ?? 0), (float) ($mapping['offset_y'] ?? 0), (float) ($mapping['offset_z'] ?? 0), (float) ($mapping['speed'] ?? 0), (int) ($mapping['count'] ?? 0), $arguments];
}

function generateEffects(string $via, string $data, array $javaStateList, array $particles) : array
{
	$javaStates = [];
	foreach ($javaStateList as $id => $state) {
		$javaStates[stateKey(...parseState($state))] = $id;
	}
	$enums = "$via/src/main/java/net/raphimc/viabedrock/protocol/data/enums";
	$bedrockEvents = readEnum("$enums/bedrock/generated/LevelEvent.java");
	$javaEvents = readEnum("$enums/java/LevelEvent.java");
	$particleTypes = readEnum("$enums/bedrock/generated/ParticleType.java");

	$levelEvents = [];
	foreach (readJson("$data/custom/level_event_mappings.json") as $name => $mapping) {
		$id = $bedrockEvents[$name] ?? throw new RuntimeException("Unknown Bedrock level event $name");
		if (is_string($mapping)) {
			$levelEvents[$id] = ['event', $javaEvents[$mapping], null];
		} elseif (isset($mapping['sound'])) {
			$pitchFromData = in_array($name, ['SoundClick', 'SoundClickFail', 'SoundOpenDoor', 'SoundFizz', 'SoundInfinityArrowPickup', 'SoundAmethystResonate'], true);
			$levelEvents[$id] = ['sound', $mapping['sound'], isset($mapping['event']) ? $javaEvents[$mapping['event']] : null, $mapping['data'] ?? null, $pitchFromData];
		} elseif (isset($mapping['event'])) {
			$levelEvents[$id] = ['event', $javaEvents[$mapping['event']], $mapping['data'] ?? null];
		} elseif (($particle = particle($mapping, $particles, $javaStates)) !== null) {
			$levelEvents[$id] = ['particle', $particle];
		}
	}
	report('Level events', count($levelEvents), count($bedrockEvents));

	// arguments the event data fills in, block_data is a Bedrock block and color_data an RGB colour
	$fromData = [
		'Terrain' => [['block_data', 0]],
		'BrushDust' => [['block_data', 0]],
		'FallingDust' => [['color_data', 0], ['color_data', 0], ['float', 1]],
		'MobSpell' => [['color_data', 0]],
		'MobSpellAmbient' => [['color_data', 0]],
		'MobSpellInstantaneous' => [['color_data', 0]],
	];
	$levelEventParticles = [];
	foreach (readJson("$data/custom/level_event_particle_mappings.json") as $name => $mapping) {
		if (str_starts_with($name, 'Eyeblossom')) {
			continue;
		}
		$particle = particle($mapping, $particles, $javaStates);
		if ($particle !== null && isset($fromData[$name])) {
			$particle[6] = $fromData[$name];
		}
		if ($particle !== null) {
			$levelEventParticles[$particleTypes[$name] ?? throw new RuntimeException("Unknown Bedrock particle type $name")] = $particle;
		}
	}
	report('Level event particles', count($levelEventParticles), count($particleTypes));

	$namedParticles = [];
	$named = readJson("$data/custom/particle_mappings.json");
	foreach ($named as $name => $mapping) {
		$particle = particle($mapping, $particles, $javaStates);
		if ($particle !== null) {
			$namedParticles[$name] = $particle;
		}
	}
	report('Particles', count($namedParticles), count($named));

	return [
		'level_events' => $levelEvents,
		'level_event_particles' => $levelEventParticles,
		'particles' => $namedParticles,
	];
}

if ($argc < 3 || $argc > 4) {
	fwrite(STDERR, "Usage: php tools/mappings/generate.php <ViaBedrock> <BedrockData> [output]\n");
	exit(1);
}

$aquaRelay = getenv('AQUARELAY_PATH') ?: dirname(__DIR__, 4) . '/AquaRelay';
require $aquaRelay . '/vendor/autoload.php';
$data = $argv[1] . '/src/main/resources/assets/viabedrock/data';
$bedrock = $argv[2];
$output = $argv[3] ?? dirname(__DIR__, 2) . '/resources/java/mappings';
if (!is_dir($output) && !mkdir($output, 0777, true)) {
	throw new RuntimeException("Could not create $output");
}

$version = readJson("$bedrock/protocol_info.json")['version'];
$bedrockVersion = implode('.', [$version['major'], $version['minor'], $version['patch']]);
$palette = readPalette("$bedrock/block_palette.nbt");
$java = readJson("$data/java/via_mappings.json");
writeJson("$output/blocks.json", generateBlocks($data, $palette, $java['blockstates'], $bedrockVersion));
writeJson("$output/items.json", generateItems($data, $bedrock, $palette, $java['items']));
writeJson("$output/entities.json", generateEntities($data, $bedrock, $java['entities']));
writeJson("$output/biomes.json", generateBiomes($data, $bedrock));
writeJson("$output/sounds.json", generateSounds($data, $palette));
writeJson("$output/effects.json", generateEffects($argv[1], $data, $java['blockstates'], $java['particles']));
