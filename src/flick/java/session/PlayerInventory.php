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
use pocketmine\network\mcpe\protocol\ItemStackRequestPacket;
use pocketmine\network\mcpe\protocol\types\inventory\ContainerIds;
use pocketmine\network\mcpe\protocol\types\inventory\ContainerUIIds;
use pocketmine\network\mcpe\protocol\types\inventory\CreativeItemEntry;
use pocketmine\network\mcpe\protocol\types\inventory\FullContainerName;
use pocketmine\network\mcpe\protocol\types\inventory\ItemStack;
use pocketmine\network\mcpe\protocol\types\inventory\ItemStackWrapper;
use pocketmine\network\mcpe\protocol\types\inventory\stackrequest\CreativeCreateStackRequestAction;
use pocketmine\network\mcpe\protocol\types\inventory\stackrequest\DestroyStackRequestAction;
use pocketmine\network\mcpe\protocol\types\inventory\stackrequest\DropStackRequestAction;
use pocketmine\network\mcpe\protocol\types\inventory\stackrequest\ItemStackRequest;
use pocketmine\network\mcpe\protocol\types\inventory\stackrequest\ItemStackRequestAction;
use pocketmine\network\mcpe\protocol\types\inventory\stackrequest\ItemStackRequestSlotInfo;
use pocketmine\network\mcpe\protocol\types\inventory\stackrequest\PlaceStackRequestAction;
use pocketmine\network\mcpe\protocol\types\inventory\stackrequest\SwapStackRequestAction;
use pocketmine\network\mcpe\protocol\types\inventory\stackrequest\TakeStackRequestAction;
use pocketmine\network\mcpe\protocol\types\inventory\stackresponse\ItemStackResponse;
use pocketmine\network\mcpe\protocol\types\inventory\UIInventorySlotOffset;
use pocketmine\network\mcpe\protocol\types\inventory\WindowTypes;
use pocketmine\nbt\tag\CompoundTag;
use function array_map;
use function count;
use function in_array;
use function intdiv;
use function min;
use function range;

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

	private const CLICK_PICKUP = 0;
	private const CLICK_QUICK_MOVE = 1;
	private const CLICK_SWAP = 2;
	private const CLICK_QUICK_CRAFT = 5;
	private const CLICK_PICKUP_ALL = 6;
	private const DRAG_START = 0;
	private const DRAG_ADD = 1;
	private const DRAG_END = 2;
	private const DRAG_SPLIT = 0;
	private const DRAG_ONE_EACH = 1;
	private const SWAP_OFFHAND = 40;
	private const CLICK_OUTSIDE = -999;
	private const DEFAULT_MAX_STACK = 64;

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
	private int $openSize = 0;
	private int $nextRequestId = -1;
	/** @var array<int, array<int, array{int, int, ItemStackWrapper}>> request id to the slots it changed, as they were */
	private array $pendingRequests = [];
	/** @var CreativeItemEntry[] */
	private array $creativeItems = [];
	/** @var array<int, CreativeItemEntry>|null Java item id to the first creative entry giving it, built on first use */
	private ?array $creativeByJava = null;
	private ?int $dragType = null;
	/** @var int[] Java slots of the drag going on */
	private array $dragSlots = [];

	public function __construct(private readonly GameSession $session)
	{
	}

	/**
	 * @param array<int, string> $names
	 */
	public function setItemNames(array $names) : void
	{
		$this->itemNames = $names;
		$this->creativeByJava = null;
	}

	/**
	 * @param ItemStackWrapper[] $items
	 */
	public function setContent(int $windowId, array $items) : void
	{
		if ($windowId === $this->openWindow) {
			$this->items[$windowId] = $items;
			$this->openSize = count($items);
			$this->sendContainer();

			return;
		}
		if (!self::isTracked($windowId)) {
			return;
		}
		$this->items[$windowId] = $items;
		if ($windowId !== ContainerIds::UI) {
			$this->sendContent();
		}
	}

	public function setSlot(int $windowId, int $slot, ItemStackWrapper $item) : void
	{
		if ($windowId === $this->openWindow) {
			$this->items[$windowId][$slot] = $item;
			if ($this->screenSent) {
				$writer = (new PacketWriter(JavaProtocol::PLAY_C_CONTAINER_SET_SLOT))
					->varInt($this->openJavaWindow)
					->varInt(++$this->stateId)
					->short($slot);
				$this->session->sendPlay($this->writeItem($writer, $item->getItemStack()));
			}

			return;
		}
		if (!self::isTracked($windowId)) {
			return;
		}
		$this->items[$windowId][$slot] = $item;
		$javaSlot = self::toJavaSlot($windowId, $slot);
		if ($javaSlot === null) {
			return;
		}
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
		$this->session->sendPlay($this->writeItem($writer, $this->getItem(ContainerIds::UI, 0)->getItemStack()));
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
		unset($this->items[$this->openWindow]);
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
		unset($this->items[$this->openWindow]);
		$this->openWindow = null;

		return $window;
	}

	private function sendContainer() : void
	{
		if ($this->openWindow === null) {
			return;
		}
		if (!$this->screenSent) {
			[$menu, $title] = self::CONTAINER_TITLES[$this->openWindowType];
			if ($menu === self::MENU_GENERIC_9X3 && $this->openSize > 27) {
				[$menu, $title] = [self::MENU_GENERIC_9X6, 'container.chestDouble'];
			}
			$this->session->sendPlay((new PacketWriter(JavaProtocol::PLAY_C_OPEN_SCREEN))
				->varInt($this->openJavaWindow)
				->varInt($menu)
				->nbt(CompoundTag::create()->setString('translate', $title)));
			$this->screenSent = true;
		}

		$writer = (new PacketWriter(JavaProtocol::PLAY_C_CONTAINER_SET_CONTENT))
			->varInt($this->openJavaWindow)
			->varInt(++$this->stateId)
			->varInt($this->openSize + 36);
		for ($slot = 0; $slot < $this->openSize + 36; ++$slot) {
			[$windowId, $bedrockSlot] = $this->toBedrockSlot($this->openJavaWindow, $slot) ?? [-1, 0];
			$this->writeItem($writer, $this->getItem($windowId, $bedrockSlot)->getItemStack());
		}
		$this->session->sendPlay($this->writeItem($writer, $this->getItem(ContainerIds::UI, 0)->getItemStack()));
	}

	/**
	 * Java predicts every click itself, Bedrock wants each move as a stack request. Clicks that are not translated,
	 * dragging and double click for example, get undone by sending the real content back.
	 */
	public function click(int $javaWindow, int $javaSlot, int $button, int $mode) : void
	{
		$actions = match (true) {
			$mode === self::CLICK_PICKUP && ($button === 0 || $button === 1) => $this->pickup($javaWindow, $javaSlot, $button === 0),
			$mode === self::CLICK_QUICK_MOVE => $this->quickMove($javaWindow, $javaSlot),
			$mode === self::CLICK_SWAP => $this->swap($javaWindow, $javaSlot, $button),
			$mode === self::CLICK_PICKUP_ALL && $button === 0 => $this->pickupAll($javaWindow, $javaSlot),
			$mode === self::CLICK_QUICK_CRAFT => $this->drag($javaWindow, $javaSlot, $button),
			default => null,
		};
		if ($actions === null) {
			$this->resync();

			return;
		}
		if ($actions[0] !== []) {
			$this->sendRequest($actions[1], $actions[0]);
		}
	}

	/**
	 * @return array{ItemStackRequestAction[], int}|null
	 */
	private function pickup(int $javaWindow, int $javaSlot, bool $left) : ?array
	{
		$requestId = $this->nextRequestId;
		$cursor = $this->getItem(ContainerIds::UI, 0);
		$cursorStack = $cursor->getItemStack();
		$cursorInfo = new ItemStackRequestSlotInfo(new FullContainerName(ContainerUIIds::CURSOR), 0, $cursor->getStackId());

		if ($javaSlot === self::CLICK_OUTSIDE) {
			if ($cursorStack->isNull()) {
				return [[], $requestId];
			}
			$count = $left ? $cursorStack->getCount() : 1;
			$this->begin($requestId, [[ContainerIds::UI, 0]]);
			$this->setLocal(ContainerIds::UI, 0, self::withCount($cursorStack, $cursorStack->getCount() - $count), $cursor->getStackId());

			return [[new DropStackRequestAction($count, $cursorInfo, false)], $requestId];
		}

		$target = $this->toBedrockSlot($javaWindow, $javaSlot);
		if ($target === null) {
			return null;
		}
		[$windowId, $slot, $uiContainer] = $target;
		$item = $this->getItem($windowId, $slot);
		$stack = $item->getItemStack();
		$info = new ItemStackRequestSlotInfo(new FullContainerName($uiContainer), $slot, $item->getStackId());
		$this->begin($requestId, [[ContainerIds::UI, 0], [$windowId, $slot]]);

		if ($cursorStack->isNull()) {
			if ($stack->isNull()) {
				return [[], $requestId];
			}
			$count = $left ? $stack->getCount() : $stack->getCount() - intdiv($stack->getCount(), 2);
			$this->setLocal(ContainerIds::UI, 0, self::withCount($stack, $count), $requestId);
			$this->setLocal($windowId, $slot, self::withCount($stack, $stack->getCount() - $count), $item->getStackId());

			return [[new TakeStackRequestAction($count, $info, $cursorInfo)], $requestId];
		}
		if ($stack->isNull() || $stack->equalsWithoutCount($cursorStack)) {
			$space = self::DEFAULT_MAX_STACK - ($stack->isNull() ? 0 : $stack->getCount());
			$count = min($left ? $cursorStack->getCount() : 1, $space);
			if ($count <= 0) {
				return null;
			}
			$this->setLocal($windowId, $slot, self::withCount($cursorStack, ($stack->isNull() ? 0 : $stack->getCount()) + $count), $stack->isNull() ? $requestId : $item->getStackId());
			$this->setLocal(ContainerIds::UI, 0, self::withCount($cursorStack, $cursorStack->getCount() - $count), $cursor->getStackId());

			return [[new PlaceStackRequestAction($count, $cursorInfo, $info)], $requestId];
		}
		$this->setLocal($windowId, $slot, $cursorStack, $cursor->getStackId());
		$this->setLocal(ContainerIds::UI, 0, $stack, $item->getStackId());

		return [[new SwapStackRequestAction($cursorInfo, $info)], $requestId];
	}

	/**
	 * Shift click, same order as Java: into matching stacks first, then empty slots. Container slots go to the
	 * player inventory from the hotbar end backwards, everything else moves forward.
	 *
	 * @return array{ItemStackRequestAction[], int}|null
	 */
	private function quickMove(int $javaWindow, int $javaSlot) : ?array
	{
		$requestId = $this->nextRequestId;
		$source = $this->toBedrockSlot($javaWindow, $javaSlot);
		if ($source === null) {
			return null;
		}
		[$windowId, $slot, $uiContainer] = $source;
		$item = $this->getItem($windowId, $slot);
		$stack = $item->getItemStack();
		if ($stack->isNull()) {
			return [[], $requestId];
		}

		$targets = $this->quickMoveTargets($javaWindow, $javaSlot);
		$locations = [];
		foreach ($targets as $target) {
			$location = $this->toBedrockSlot($javaWindow, $target);
			if ($location !== null) {
				$locations[] = $location;
			}
		}
		$this->begin($requestId, [[$windowId, $slot], ...array_map(static fn(array $l) : array => [$l[0], $l[1]], $locations)]);

		$sourceInfo = new ItemStackRequestSlotInfo(new FullContainerName($uiContainer), $slot, $item->getStackId());
		$left = $stack->getCount();
		$actions = [];
		foreach ([true, false] as $mergePass) {
			foreach ($locations as [$toWindow, $toSlot, $toUi]) {
				if ($left <= 0) {
					break 2;
				}
				$target = $this->getItem($toWindow, $toSlot);
				$targetStack = $target->getItemStack();
				if ($mergePass ? ($targetStack->isNull() || !$targetStack->equalsWithoutCount($stack)) : !$targetStack->isNull()) {
					continue;
				}
				$count = min($left, self::DEFAULT_MAX_STACK - ($targetStack->isNull() ? 0 : $targetStack->getCount()));
				if ($count <= 0) {
					continue;
				}
				$actions[] = new PlaceStackRequestAction($count, $sourceInfo, new ItemStackRequestSlotInfo(new FullContainerName($toUi), $toSlot, $target->getStackId()));
				$this->setLocal($toWindow, $toSlot, self::withCount($stack, ($targetStack->isNull() ? 0 : $targetStack->getCount()) + $count), $targetStack->isNull() ? $requestId : $target->getStackId());
				$left -= $count;
			}
		}
		if ($actions === []) {
			return null;
		}
		$this->setLocal($windowId, $slot, self::withCount($stack, $left), $item->getStackId());

		return [$actions, $requestId];
	}

	/**
	 * @return int[] Java slots in the order Java fills them
	 */
	private function quickMoveTargets(int $javaWindow, int $javaSlot) : array
	{
		if ($javaWindow === self::JAVA_WINDOW) {
			return match (true) {
				$javaSlot >= self::JAVA_HOTBAR && $javaSlot < self::JAVA_HOTBAR + 9 => range(9, self::JAVA_HOTBAR - 1),
				$javaSlot >= 9 && $javaSlot < self::JAVA_HOTBAR => range(self::JAVA_HOTBAR, self::JAVA_HOTBAR + 8),
				default => range(9, self::JAVA_HOTBAR + 8),
			};
		}

		return $javaSlot < $this->openSize ? range($this->openSize + 35, $this->openSize) : range(0, $this->openSize - 1);
	}

	/**
	 * Double click, pulls matching items into the cursor. Like Java, partial stacks go first.
	 *
	 * @return array{ItemStackRequestAction[], int}|null
	 */
	private function pickupAll(int $javaWindow, int $javaSlot) : ?array
	{
		$requestId = $this->nextRequestId;
		$cursor = $this->getItem(ContainerIds::UI, 0);
		$cursorStack = $cursor->getItemStack();
		if ($cursorStack->isNull()) {
			return [[], $requestId];
		}
		$slots = $javaWindow === self::JAVA_WINDOW ? range(9, self::JAVA_HOTBAR + 8) : range(0, $this->openSize + 35);
		$locations = [];
		foreach ($slots as $slot) {
			$location = $slot === $javaSlot ? null : $this->toBedrockSlot($javaWindow, $slot);
			if ($location !== null) {
				$locations[] = $location;
			}
		}
		$this->begin($requestId, [[ContainerIds::UI, 0], ...array_map(static fn(array $l) : array => [$l[0], $l[1]], $locations)]);

		$cursorInfo = new ItemStackRequestSlotInfo(new FullContainerName(ContainerUIIds::CURSOR), 0, $cursor->getStackId());
		$count = $cursorStack->getCount();
		$actions = [];
		foreach ([false, true] as $fullPass) {
			foreach ($locations as [$windowId, $slot, $uiContainer]) {
				if ($count >= self::DEFAULT_MAX_STACK) {
					break 2;
				}
				$item = $this->getItem($windowId, $slot);
				$stack = $item->getItemStack();
				if ($stack->isNull() || !$stack->equalsWithoutCount($cursorStack) || ($stack->getCount() >= self::DEFAULT_MAX_STACK) !== $fullPass) {
					continue;
				}
				$take = min($stack->getCount(), self::DEFAULT_MAX_STACK - $count);
				$actions[] = new TakeStackRequestAction($take, new ItemStackRequestSlotInfo(new FullContainerName($uiContainer), $slot, $item->getStackId()), $cursorInfo);
				$this->setLocal($windowId, $slot, self::withCount($stack, $stack->getCount() - $take), $item->getStackId());
				$count += $take;
			}
		}
		if ($actions === []) {
			return [[], $requestId];
		}
		$this->setLocal(ContainerIds::UI, 0, self::withCount($cursorStack, $count), $cursor->getStackId());

		return [$actions, $requestId];
	}

	/**
	 * Dragging the cursor over slots. Java sends a start, one packet per slot and an end, only the end moves items.
	 * The button holds the drag type in its upper bits and the stage in the lower two.
	 *
	 * @return array{ItemStackRequestAction[], int}|null
	 */
	private function drag(int $javaWindow, int $javaSlot, int $button) : ?array
	{
		$requestId = $this->nextRequestId;
		$type = $button >> 2;
		$stage = $button & 3;
		if ($stage === self::DRAG_START) {
			$this->dragType = $type;
			$this->dragSlots = [];

			return [[], $requestId];
		}
		if ($this->dragType !== $type || ($type !== self::DRAG_SPLIT && $type !== self::DRAG_ONE_EACH)) {
			$this->dragType = null;

			return $stage === self::DRAG_END ? null : [[], $requestId];
		}
		if ($stage === self::DRAG_ADD) {
			if (!in_array($javaSlot, $this->dragSlots, true)) {
				$this->dragSlots[] = $javaSlot;
			}

			return [[], $requestId];
		}

		$slots = $this->dragSlots;
		$this->dragType = null;
		$this->dragSlots = [];
		$cursor = $this->getItem(ContainerIds::UI, 0);
		$cursorStack = $cursor->getItemStack();
		if ($cursorStack->isNull() || $slots === []) {
			return [[], $requestId];
		}
		$each = $type === self::DRAG_SPLIT ? intdiv($cursorStack->getCount(), count($slots)) : 1;
		if ($each <= 0) {
			return null;
		}
		$locations = [];
		foreach ($slots as $slot) {
			$location = $this->toBedrockSlot($javaWindow, $slot);
			if ($location === null) {
				return null;
			}
			$locations[] = $location;
		}
		$this->begin($requestId, [[ContainerIds::UI, 0], ...array_map(static fn(array $l) : array => [$l[0], $l[1]], $locations)]);

		$cursorInfo = new ItemStackRequestSlotInfo(new FullContainerName(ContainerUIIds::CURSOR), 0, $cursor->getStackId());
		$left = $cursorStack->getCount();
		$actions = [];
		foreach ($locations as [$windowId, $slot, $uiContainer]) {
			$item = $this->getItem($windowId, $slot);
			$stack = $item->getItemStack();
			if (!$stack->isNull() && !$stack->equalsWithoutCount($cursorStack)) {
				continue;
			}
			$current = $stack->isNull() ? 0 : $stack->getCount();
			$count = min($each, $left, self::DEFAULT_MAX_STACK - $current);
			if ($count <= 0) {
				continue;
			}
			$actions[] = new PlaceStackRequestAction($count, $cursorInfo, new ItemStackRequestSlotInfo(new FullContainerName($uiContainer), $slot, $item->getStackId()));
			$this->setLocal($windowId, $slot, self::withCount($cursorStack, $current + $count), $stack->isNull() ? $requestId : $item->getStackId());
			$left -= $count;
		}
		if ($actions === []) {
			return null;
		}
		$this->setLocal(ContainerIds::UI, 0, self::withCount($cursorStack, $left), $cursor->getStackId());

		return [$actions, $requestId];
	}

	/**
	 * Number keys and F, swaps the slot with a hotbar slot or the offhand.
	 *
	 * @return array{ItemStackRequestAction[], int}|null
	 */
	private function swap(int $javaWindow, int $javaSlot, int $button) : ?array
	{
		$requestId = $this->nextRequestId;
		$source = $this->toBedrockSlot($javaWindow, $javaSlot);
		$other = match (true) {
			$button >= 0 && $button < 9 => [ContainerIds::INVENTORY, $button, ContainerUIIds::HOTBAR],
			$button === self::SWAP_OFFHAND => [ContainerIds::OFFHAND, 0, ContainerUIIds::OFFHAND],
			default => null,
		};
		if ($source === null || $other === null) {
			return null;
		}
		$a = $this->getItem($source[0], $source[1]);
		$b = $this->getItem($other[0], $other[1]);
		if ($source[0] === $other[0] && $source[1] === $other[1] || ($a->getItemStack()->isNull() && $b->getItemStack()->isNull())) {
			return [[], $requestId];
		}
		$this->begin($requestId, [[$source[0], $source[1]], [$other[0], $other[1]]]);
		$this->setLocal($source[0], $source[1], $b->getItemStack(), $b->getStackId());
		$this->setLocal($other[0], $other[1], $a->getItemStack(), $a->getStackId());

		return [[new SwapStackRequestAction(
			new ItemStackRequestSlotInfo(new FullContainerName($source[2]), $source[1], $a->getStackId()),
			new ItemStackRequestSlotInfo(new FullContainerName($other[2]), $other[1], $b->getStackId())
		)], $requestId];
	}

	/**
	 * @param CreativeItemEntry[] $entries
	 */
	public function setCreativeItems(array $entries) : void
	{
		$this->creativeItems = $entries;
		$this->creativeByJava = null;
	}

	/**
	 * The creative screen sets player inventory slots directly, slot -1 drops the item. Bedrock only creates what
	 * its creative menu has, items that are not in there get undone.
	 */
	public function setCreativeSlot(int $javaSlot, ?int $javaItem, int $count) : void
	{
		$requestId = $this->nextRequestId;
		$entry = null;
		if ($javaItem !== null) {
			$entry = $this->getCreativeEntry($javaItem);
			if ($entry === null) {
				$this->resync();

				return;
			}
		}
		$created = new ItemStackRequestSlotInfo(new FullContainerName(ContainerUIIds::CREATED_OUTPUT), UIInventorySlotOffset::CREATED_ITEM_OUTPUT, $requestId);

		if ($javaSlot === -1) {
			if ($entry !== null) {
				$this->nextRequestId -= 2;
				$this->sendRequest($requestId, [new CreativeCreateStackRequestAction($entry->getEntryId(), 1), new DropStackRequestAction($count, $created, false)]);
			}

			return;
		}
		$target = $this->toBedrockSlot(self::JAVA_WINDOW, $javaSlot);
		if ($target === null) {
			$this->resync();

			return;
		}
		[$windowId, $slot, $uiContainer] = $target;
		$item = $this->getItem($windowId, $slot);
		$actions = [];
		if (!$item->getItemStack()->isNull()) {
			$actions[] = new DestroyStackRequestAction($item->getItemStack()->getCount(), new ItemStackRequestSlotInfo(new FullContainerName($uiContainer), $slot, $item->getStackId()));
		}
		$stack = ItemStack::null();
		if ($entry !== null) {
			$actions[] = new CreativeCreateStackRequestAction($entry->getEntryId(), 1);
			$actions[] = new PlaceStackRequestAction($count, $created, new ItemStackRequestSlotInfo(new FullContainerName($uiContainer), $slot, 0));
			$stack = self::withCount($entry->getItem(), $count);
		}
		if ($actions === []) {
			return;
		}
		$this->begin($requestId, [[$windowId, $slot]]);
		$this->setLocal($windowId, $slot, $stack, $requestId);
		$this->sendRequest($requestId, $actions);
	}

	private function getCreativeEntry(int $javaItem) : ?CreativeItemEntry
	{
		if ($this->creativeByJava === null) {
			$this->creativeByJava = [];
			foreach ($this->creativeItems as $entry) {
				$javaId = $this->toJavaItem($entry->getItem());
				if ($javaId !== null && !isset($this->creativeByJava[$javaId])) {
					$this->creativeByJava[$javaId] = $entry;
				}
			}
		}

		return $this->creativeByJava[$javaItem] ?? null;
	}

	/**
	 * @param ItemStackRequestAction[] $actions
	 */
	private function sendRequest(int $requestId, array $actions) : void
	{
		$this->session->getClient()->sendPacket(ItemStackRequestPacket::create([new ItemStackRequest($requestId, $actions, [], 0)]));
	}

	/**
	 * @param array<int, array{int, int}> $slots
	 */
	private function begin(int $requestId, array $slots) : void
	{
		$this->nextRequestId -= 2;
		foreach ($slots as [$windowId, $slot]) {
			$this->pendingRequests[$requestId][] = [$windowId, $slot, $this->getItem($windowId, $slot)];
		}
	}

	/**
	 * Takes the stack ids the server gave out, or rolls the slots back when it said no.
	 */
	public function onStackResponse(ItemStackResponse $response) : void
	{
		$before = $this->pendingRequests[$response->getRequestId()] ?? null;
		unset($this->pendingRequests[$response->getRequestId()]);
		if ($response->getResult() !== ItemStackResponse::RESULT_OK) {
			foreach ($before ?? [] as [$windowId, $slot, $item]) {
				$this->items[$windowId][$slot] = $item;
			}
			$this->resync();

			return;
		}
		foreach ($response->getContainerInfos() ?? [] as $container) {
			foreach ($container->getSlots() as $info) {
				$location = $this->fromUiSlot($container->getContainerName()->getContainerId(), $info->getSlot());
				if ($location === null) {
					continue;
				}
				[$windowId, $slot] = $location;
				$stack = $this->getItem($windowId, $slot)->getItemStack();
				$this->setLocal($windowId, $slot, self::withCount($stack, $info->getCount()), $info->getItemStackId() ?? 0);
			}
		}
	}

	private function resync() : void
	{
		$this->sendContent();
		$this->sendContainer();
	}

	private function getItem(int $windowId, int $slot) : ItemStackWrapper
	{
		return $this->items[$windowId][$slot] ?? new ItemStackWrapper(0, ItemStack::null());
	}

	private function setLocal(int $windowId, int $slot, ItemStack $stack, int $stackId) : void
	{
		$this->items[$windowId][$slot] = $stack->isNull() ? new ItemStackWrapper(0, ItemStack::null()) : new ItemStackWrapper($stackId, $stack);
	}

	private static function withCount(ItemStack $stack, int $count) : ItemStack
	{
		return $count <= 0 ? ItemStack::null() : new ItemStack($stack->getId(), $stack->getMeta(), $count, $stack->getBlockRuntimeId(), $stack->getRawExtraData());
	}

	/**
	 * Java slot to Bedrock window, slot and the UI container name stack requests use.
	 *
	 * @return array{int, int, int}|null
	 */
	private function toBedrockSlot(int $javaWindow, int $javaSlot) : ?array
	{
		if ($javaWindow === self::JAVA_WINDOW) {
			return match (true) {
				$javaSlot >= self::JAVA_ARMOR && $javaSlot < self::JAVA_ARMOR + 4 => [ContainerIds::ARMOR, $javaSlot - self::JAVA_ARMOR, ContainerUIIds::ARMOR],
				$javaSlot >= 9 && $javaSlot < self::JAVA_HOTBAR => [ContainerIds::INVENTORY, $javaSlot, ContainerUIIds::INVENTORY],
				$javaSlot >= self::JAVA_HOTBAR && $javaSlot < self::JAVA_HOTBAR + 9 => [ContainerIds::INVENTORY, $javaSlot - self::JAVA_HOTBAR, ContainerUIIds::HOTBAR],
				$javaSlot === self::JAVA_OFFHAND => [ContainerIds::OFFHAND, 0, ContainerUIIds::OFFHAND],
				default => null,
			};
		}
		if ($this->openWindow === null || $javaWindow !== $this->openJavaWindow || $javaSlot < 0) {
			return null;
		}

		return match (true) {
			$javaSlot < $this->openSize => [$this->openWindow, $javaSlot, ContainerUIIds::LEVEL_ENTITY],
			$javaSlot < $this->openSize + 27 => [ContainerIds::INVENTORY, $javaSlot - $this->openSize + 9, ContainerUIIds::INVENTORY],
			$javaSlot < $this->openSize + 36 => [ContainerIds::INVENTORY, $javaSlot - $this->openSize - 27, ContainerUIIds::HOTBAR],
			default => null,
		};
	}

	/**
	 * @return array{int, int}|null
	 */
	private function fromUiSlot(int $uiContainer, int $slot) : ?array
	{
		return match ($uiContainer) {
			ContainerUIIds::HOTBAR, ContainerUIIds::INVENTORY, ContainerUIIds::COMBINED_HOTBAR_AND_INVENTORY => [ContainerIds::INVENTORY, $slot],
			ContainerUIIds::ARMOR => [ContainerIds::ARMOR, $slot],
			ContainerUIIds::OFFHAND => [ContainerIds::OFFHAND, $slot],
			ContainerUIIds::CURSOR => [ContainerIds::UI, 0],
			ContainerUIIds::LEVEL_ENTITY => $this->openWindow === null ? null : [$this->openWindow, $slot],
			default => null,
		};
	}

	private static function isTracked(int $windowId) : bool
	{
		return $windowId === ContainerIds::INVENTORY || $windowId === ContainerIds::ARMOR || $windowId === ContainerIds::OFFHAND || $windowId === ContainerIds::UI;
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
	public function writeItem(PacketWriter $writer, ItemStack $item) : PacketWriter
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
