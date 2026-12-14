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
use pocketmine\network\mcpe\protocol\types\inventory\WindowTypes;
use pocketmine\nbt\tag\CompoundTag;
use function count;

/**
 * The player's own inventory as Bedrock sent it, shown to Java as window 0. Java slot layout there: 5-8 armor,
 * 9-35 main inventory, 36-44 hotbar, 45 offhand. Also the one container window the server has open, which Java
 * shows with the player's main inventory and hotbar after the container slots.
 */
final class PlayerInventory
{
	private const JAVA_WINDOW = 0;
	private const JAVA_SIZE = 46;
	private const JAVA_ARMOR = 5;
	private const JAVA_HOTBAR = 36;
	private const JAVA_OFFHAND = 45;

	private const MENU_GENERIC_9X3 = 2;
	private const MENU_GENERIC_9X6 = 5;
	private const MENU_GENERIC_3X3 = 6;
	private const MENU_HOPPER = 16;

	/** Bedrock window type to Java menu and title. */
	private const CONTAINER_TITLES = [
		WindowTypes::CONTAINER => [self::MENU_GENERIC_9X3, 'container.chest'],
		WindowTypes::MINECART_CHEST => [self::MENU_GENERIC_9X3, 'entity.minecraft.chest_minecart'],
		WindowTypes::DISPENSER => [self::MENU_GENERIC_3X3, 'container.dispenser'],
		WindowTypes::DROPPER => [self::MENU_GENERIC_3X3, 'container.dropper'],
		WindowTypes::HOPPER => [self::MENU_HOPPER, 'container.hopper'],
		WindowTypes::MINECART_HOPPER => [self::MENU_HOPPER, 'entity.minecraft.hopper_minecart'],
	];

	/** @var array<int, string> Bedrock network item id to string id */
	private array $itemNames = [];
	/** @var array<int, array<int, ItemStackWrapper>> window id, slot */
	private array $items = [];
	private int $stateId = 0;
	private ?int $openWindow = null;
	private int $openWindowType = 0;
	private int $openJavaWindow = 0;
	private bool $screenSent = false;
	private int $nextJavaWindow = 0;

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
		if ($windowId === $this->openWindow) {
			$this->sendContainer($items);

			return;
		}
		if (!self::isTracked($windowId)) {
			return;
		}
		$this->items[$windowId] = $items;
		$this->sendContent();
	}

	public function setSlot(int $windowId, int $slot, ItemStackWrapper $item) : void
	{
		if ($windowId === $this->openWindow) {
			if ($this->screenSent) {
				$writer = (new PacketWriter(JavaProtocol::PLAY_C_CONTAINER_SET_SLOT))
					->varInt($this->openJavaWindow)
					->varInt(++$this->stateId)
					->short($slot);
				$this->session->sendPlay($this->writeItem($writer, $item->getItemStack()));
			}

			return;
		}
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

	/**
	 * Java needs the size up front and a Bedrock chest does not say if it is a double one, so the screen opens once
	 * the content arrives. Window types Java has no matching screen for are closed again right away.
	 */
	public function openContainer(int $windowId, int $windowType) : bool
	{
		if (!isset(self::CONTAINER_TITLES[$windowType])) {
			return false;
		}
		$this->closeContainer();
		$this->openWindow = $windowId;
		$this->openWindowType = $windowType;
		$this->openJavaWindow = $this->nextJavaWindow = $this->nextJavaWindow % 100 + 1;
		$this->screenSent = false;

		return true;
	}

	/**
	 * Server closed it, Java closes too.
	 */
	public function closeContainer() : void
	{
		if ($this->openWindow === null) {
			return;
		}
		if ($this->screenSent) {
			$this->session->sendPlay((new PacketWriter(JavaProtocol::PLAY_C_CONTAINER_CLOSE))->varInt($this->openJavaWindow));
		}
		$this->openWindow = null;
	}

	/**
	 * Java closed the screen, returns the Bedrock window id and type to close on the server.
	 *
	 * @return array{int, int}|null
	 */
	public function onJavaClose(int $javaWindow) : ?array
	{
		if ($this->openWindow === null || $javaWindow !== $this->openJavaWindow) {
			return null;
		}
		$window = [$this->openWindow, $this->openWindowType];
		$this->openWindow = null;

		return $window;
	}

	/**
	 * @param ItemStackWrapper[] $items
	 */
	private function sendContainer(array $items) : void
	{
		$size = count($items);
		if (!$this->screenSent) {
			[$menu, $title] = self::CONTAINER_TITLES[$this->openWindowType];
			if ($menu === self::MENU_GENERIC_9X3 && $size > 27) {
				[$menu, $title] = [self::MENU_GENERIC_9X6, 'container.chestDouble'];
			}
			$this->session->sendPlay((new PacketWriter(JavaProtocol::PLAY_C_OPEN_SCREEN))
				->varInt($this->openJavaWindow)
				->varInt($menu)
				->nbt(CompoundTag::create()->setString('translate', $title)));
			$this->screenSent = true;
		}

		$player = $this->items[ContainerIds::INVENTORY] ?? [];
		$writer = (new PacketWriter(JavaProtocol::PLAY_C_CONTAINER_SET_CONTENT))
			->varInt($this->openJavaWindow)
			->varInt(++$this->stateId)
			->varInt($size + 36);
		foreach ($items as $item) {
			$this->writeItem($writer, $item->getItemStack());
		}
		for ($slot = 9; $slot < 36; ++$slot) {
			$this->writeItem($writer, ($player[$slot] ?? null)?->getItemStack() ?? ItemStack::null());
		}
		for ($slot = 0; $slot < 9; ++$slot) {
			$this->writeItem($writer, ($player[$slot] ?? null)?->getItemStack() ?? ItemStack::null());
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
