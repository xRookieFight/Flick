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

namespace flick\java\protocol;

use pocketmine\nbt\BigEndianNbtSerializer;
use pocketmine\nbt\NbtDataException;
use pocketmine\nbt\tag\Tag;
use Ramsey\Uuid\Uuid;
use Ramsey\Uuid\UuidInterface;
use function mb_strlen;
use function ord;
use function strlen;
use function substr;
use function unpack;

/**
 * Reads Java Edition packet fields, everything is big endian.
 */
final class PacketReader
{
	private int $offset = 0;

	public function __construct(private readonly string $buffer) {}

	public function getOffset() : int
	{
		return $this->offset;
	}

	public function remaining() : int
	{
		return strlen($this->buffer) - $this->offset;
	}

	/**
	 * @throws PacketDecodeException
	 */
	public function get(int $length) : string
	{
		if ($length < 0 || $this->remaining() < $length) {
			throw new PacketDecodeException("Wanted $length bytes, only {$this->remaining()} left");
		}
		$data = substr($this->buffer, $this->offset, $length);
		$this->offset += $length;

		return $data;
	}

	public function getRemaining() : string
	{
		return $this->get($this->remaining());
	}

	public function varInt() : int
	{
		$value = VarInt::read($this->buffer, $this->offset);
		if ($value === null) {
			throw new PacketDecodeException('Unexpected end of VarInt');
		}

		return $value;
	}

	public function varLong() : int
	{
		return VarInt::readLong($this->buffer, $this->offset);
	}

	public function bool() : bool
	{
		return $this->byte() !== 0;
	}

	public function byte() : int
	{
		return ord($this->get(1));
	}

	public function signedByte() : int
	{
		$value = $this->byte();

		return $value >= 0x80 ? $value - 0x100 : $value;
	}

	public function unsignedShort() : int
	{
		return unpack('n', $this->get(2))[1];
	}

	public function short() : int
	{
		$value = $this->unsignedShort();

		return $value >= 0x8000 ? $value - 0x10000 : $value;
	}

	public function int() : int
	{
		$value = unpack('N', $this->get(4))[1];

		return $value >= 0x80000000 ? $value - 0x100000000 : $value;
	}

	public function long() : int
	{
		return unpack('J', $this->get(8))[1];
	}

	public function float() : float
	{
		return unpack('G', $this->get(4))[1];
	}

	public function double() : float
	{
		return unpack('E', $this->get(8))[1];
	}

	/**
	 * @param int $maxLength in characters, like the client counts them
	 */
	public function string(int $maxLength = 32767) : string
	{
		$length = $this->varInt();
		if ($length < 0 || $length > $maxLength * 3) {
			throw new PacketDecodeException("String of $length bytes is too long");
		}
		$value = $this->get($length);
		if (mb_strlen($value, 'UTF-8') > $maxLength) {
			throw new PacketDecodeException("String is longer than $maxLength characters");
		}

		return $value;
	}

	public function byteArray(int $maxLength = 1048576) : string
	{
		$length = $this->varInt();
		if ($length < 0 || $length > $maxLength) {
			throw new PacketDecodeException("Byte array of $length bytes is too long");
		}

		return $this->get($length);
	}

	public function uuid() : UuidInterface
	{
		return Uuid::fromBytes($this->get(16));
	}

	/**
	 * @return array{int, int, int}
	 */
	public function position() : array
	{
		$value = $this->long();
		$x = $value >> 38;
		$y = ($value << 52) >> 52;
		$z = ($value << 26) >> 38;

		return [$x, $y, $z];
	}

	/**
	 * Network NBT: a type byte and the payload, the root has no name.
	 */
	public function nbt() : ?Tag
	{
		$type = $this->byte();
		if ($type === 0) {
			return null;
		}
		$offset = $this->offset;
		try {
			$tag = (new BigEndianNbtSerializer())->readHeadless($this->buffer, $type, $offset, 512);
		} catch (NbtDataException $e) {
			throw new PacketDecodeException('Bad NBT: ' . $e->getMessage(), 0, $e);
		}
		$this->offset = $offset;

		return $tag;
	}
}
