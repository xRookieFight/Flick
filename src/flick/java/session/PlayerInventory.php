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
use pocketmine\network\mcpe\protocol\types\inventory\ContainerIds;
use pocketmine\network\mcpe\protocol\types\inventory\ItemStack;
use pocketmine\network\mcpe\protocol\types\inventory\ItemStackWrapper;

/**
 * The player's own inventory as Bedrock sent it, shown to Java as window 0. Java slot layout there: 5-8 armor,
 * 9-35 main inventory, 36-44 hotbar, 45 offhand.
 */
final class PlayerInventory
{
	private const JAVA_WINDOW = 0;
	private const JAVA_SIZE = 46;
	private const JAVA_ARMOR = 5;
	private const JAVA_HOTBAR = 36;
	private const JAVA_OFFHAND = 45;

	/** @var array<int, string> Bedrock network item id to string id */
	private array $itemNames = [];
	/** @var array<int, array<int, ItemStackWrapper>> window id, slot */
	private array $items = [];
	private int $stateId = 0;

	public function __construct(private readonly GameSession $session)
	{
	}

	/**
	 * @param array<int, string> $names
	 */
	public function setItemNames(array $names) : void
	{
		$this->itemNames = $names;
	}

	/**
	 * @param ItemStackWrapper[] $items
	 */
	public function setContent(int $windowId, array $items) : void
	{
		if (!self::isTracked($windowId)) {
			return;
		}
		$this->items[$windowId] = $items;
		$this->sendContent();
	}

	public function setSlot(int $windowId, int $slot, ItemStackWrapper $item) : void
	{
		$javaSlot = self::toJavaSlot($windowId, $slot);
		if ($javaSlot === null) {
			return;
		}
		$this->items[$windowId][$slot] = $item;
		$writer = (new PacketWriter(JavaProtocol::PLAY_C_CONTAINER_SET_SLOT))
			->varInt(self::JAVA_WINDOW)
			->varInt(++$this->stateId)
			->short($javaSlot);
		$this->session->sendPlay($this->writeItem($writer, $item->getItemStack()));
	}

	public function getHotbarItem(int $slot) : ItemStackWrapper
	{
		return $this->items[ContainerIds::INVENTORY][$slot] ?? ItemStackWrapper::legacy(ItemStack::null());
	}

	public function sendContent() : void
	{
		$javaItems = [];
		foreach ($this->items as $windowId => $items) {
			foreach ($items as $slot => $item) {
				$javaSlot = self::toJavaSlot($windowId, $slot);
				if ($javaSlot !== null) {
					$javaItems[$javaSlot] = $item->getItemStack();
				}
			}
		}
		$writer = (new PacketWriter(JavaProtocol::PLAY_C_CONTAINER_SET_CONTENT))
			->varInt(self::JAVA_WINDOW)
			->varInt(++$this->stateId)
			->varInt(self::JAVA_SIZE);
		for ($slot = 0; $slot < self::JAVA_SIZE; ++$slot) {
			$this->writeItem($writer, $javaItems[$slot] ?? ItemStack::null());
		}
		$this->session->sendPlay($this->writeItem($writer, ItemStack::null()));
	}

	private static function isTracked(int $windowId) : bool
	{
		return $windowId === ContainerIds::INVENTORY || $windowId === ContainerIds::ARMOR || $windowId === ContainerIds::OFFHAND;
	}

	public static function toJavaSlot(int $windowId, int $slot) : ?int
	{
		return match (true) {
			$windowId === ContainerIds::INVENTORY && $slot >= 0 && $slot < 9 => self::JAVA_HOTBAR + $slot,
			$windowId === ContainerIds::INVENTORY && $slot >= 9 && $slot < 36 => $slot,
			$windowId === ContainerIds::ARMOR && $slot >= 0 && $slot < 4 => self::JAVA_ARMOR + $slot,
			$windowId === ContainerIds::OFFHAND && $slot === 0 => self::JAVA_OFFHAND,
			default => null,
		};
	}

	/**
	 * Java item stacks: count, then item id and an empty component patch when not empty. Items Java has no match for
	 * show up as empty slots.
	 */
	private function writeItem(PacketWriter $writer, ItemStack $item) : PacketWriter
	{
		$javaId = $this->toJavaItem($item);
		if ($javaId === null || $item->getCount() <= 0) {
			return $writer->varInt(0);
		}

		return $writer->varInt($item->getCount())->varInt($javaId)->varInt(0)->varInt(0);
	}

	private function toJavaItem(ItemStack $item) : ?int
	{
		$name = $this->itemNames[$item->getId()] ?? null;
		if ($name === null || $item->getId() === 0) {
			return null;
		}
		$plugin = $this->session->getEdition();
		$block = $item->getBlockRuntimeId();
		if ($block !== 0 && $this->session->getStartGame()?->blockNetworkIdsAreHashes !== true) {
			$block = $plugin->getBlockMapper()->hashOfRuntimeId($block);
		}

		return $plugin->getItemMapper()->toJava($name, $item->getMeta(), $block);
	}
}
