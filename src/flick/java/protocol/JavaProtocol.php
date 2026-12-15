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

/**
 * Packet ids of Java Edition 26.2. Play ids follow the 26.1 packet set, 26.2 did not change it, and configuration
 * ids are still the ones from 1.21.9.
 */
final class JavaProtocol
{
	public const VERSION = 776;
	public const VERSION_NAME = '26.2';

	public const HANDSHAKE_INTENTION = 0x00;
	public const INTENT_STATUS = 1;
	public const INTENT_LOGIN = 2;
	public const INTENT_TRANSFER = 3;

	public const STATUS_C_RESPONSE = 0x00;
	public const STATUS_C_PONG = 0x01;
	public const STATUS_S_REQUEST = 0x00;
	public const STATUS_S_PING = 0x01;

	public const LOGIN_C_DISCONNECT = 0x00;
	public const LOGIN_C_HELLO = 0x01;
	public const LOGIN_C_FINISHED = 0x02;
	public const LOGIN_C_COMPRESSION = 0x03;
	public const LOGIN_S_HELLO = 0x00;
	public const LOGIN_S_KEY = 0x01;
	public const LOGIN_S_CUSTOM_QUERY_ANSWER = 0x02;
	public const LOGIN_S_ACKNOWLEDGED = 0x03;

	public const CONFIG_C_CUSTOM_PAYLOAD = 0x01;
	public const CONFIG_C_DISCONNECT = 0x02;
	public const CONFIG_C_FINISH = 0x03;
	public const CONFIG_C_KEEP_ALIVE = 0x04;
	public const CONFIG_C_REGISTRY_DATA = 0x07;
	public const CONFIG_C_UPDATE_ENABLED_FEATURES = 0x0c;
	public const CONFIG_C_UPDATE_TAGS = 0x0d;
	public const CONFIG_S_CLIENT_INFORMATION = 0x00;
	public const CONFIG_S_CUSTOM_PAYLOAD = 0x02;
	public const CONFIG_S_FINISH = 0x03;
	public const CONFIG_S_KEEP_ALIVE = 0x04;
	public const CONFIG_S_SELECT_KNOWN_PACKS = 0x07;

	public const PLAY_C_ADD_ENTITY = 1;
	public const PLAY_C_ANIMATE = 2;
	public const PLAY_C_BLOCK_CHANGED_ACK = 4;
	public const PLAY_C_BLOCK_DESTRUCTION = 5;
	public const PLAY_C_BLOCK_UPDATE = 8;
	public const PLAY_C_BOSS_EVENT = 9;
	public const PLAY_C_CHANGE_DIFFICULTY = 10;
	public const PLAY_C_CHUNK_BATCH_FINISHED = 11;
	public const PLAY_C_CHUNK_BATCH_START = 12;
	public const PLAY_C_CLEAR_TITLES = 14;
	public const PLAY_C_COMMANDS = 16;
	public const PLAY_C_CONTAINER_CLOSE = 17;
	public const PLAY_C_CONTAINER_SET_CONTENT = 18;
	public const PLAY_C_CONTAINER_SET_SLOT = 20;
	public const PLAY_C_DISCONNECT = 32;
	public const PLAY_C_ENTITY_EVENT = 34;
	public const PLAY_C_ENTITY_POSITION_SYNC = 35;
	public const PLAY_C_FORGET_LEVEL_CHUNK = 37;
	public const PLAY_C_GAME_EVENT = 38;
	public const PLAY_C_HURT_ANIMATION = 42;
	public const PLAY_C_INITIALIZE_BORDER = 43;
	public const PLAY_C_KEEP_ALIVE = 44;
	public const PLAY_C_LEVEL_CHUNK_WITH_LIGHT = 45;
	public const PLAY_C_LEVEL_EVENT = 46;
	public const PLAY_C_LEVEL_PARTICLES = 47;
	public const PLAY_C_LOGIN = 49;
	public const PLAY_C_MOVE_ENTITY_POS = 53;
	public const PLAY_C_MOVE_ENTITY_POS_ROT = 54;
	public const PLAY_C_MOVE_ENTITY_ROT = 56;
	public const PLAY_C_OPEN_SCREEN = 59;
	public const PLAY_C_PLAYER_ABILITIES = 64;
	public const PLAY_C_PLAYER_COMBAT_KILL = 68;
	public const PLAY_C_PLAYER_INFO_REMOVE = 69;
	public const PLAY_C_PLAYER_INFO_UPDATE = 70;
	public const PLAY_C_PLAYER_POSITION = 72;
	public const PLAY_C_REMOVE_ENTITIES = 77;
	public const PLAY_C_RESET_SCORE = 79;
	public const PLAY_C_RESPAWN = 82;
	public const PLAY_C_ROTATE_HEAD = 83;
	public const PLAY_C_SECTION_BLOCKS_UPDATE = 84;
	public const PLAY_C_SET_ACTION_BAR_TEXT = 87;
	public const PLAY_C_SET_CHUNK_CACHE_CENTER = 94;
	public const PLAY_C_SET_CHUNK_CACHE_RADIUS = 95;
	public const PLAY_C_SET_DEFAULT_SPAWN_POSITION = 97;
	public const PLAY_C_SET_DISPLAY_OBJECTIVE = 98;
	public const PLAY_C_SET_ENTITY_DATA = 99;
	public const PLAY_C_SET_ENTITY_MOTION = 101;
	public const PLAY_C_SET_EQUIPMENT = 102;
	public const PLAY_C_SET_EXPERIENCE = 103;
	public const PLAY_C_SET_HEALTH = 104;
	public const PLAY_C_SET_HELD_SLOT = 105;
	public const PLAY_C_SET_OBJECTIVE = 106;
	public const PLAY_C_SET_PLAYER_INVENTORY = 108;
	public const PLAY_C_SET_SCORE = 110;
	public const PLAY_C_SET_SIMULATION_DISTANCE = 111;
	public const PLAY_C_SET_SUBTITLE_TEXT = 112;
	public const PLAY_C_SET_TIME = 113;
	public const PLAY_C_SET_TITLE_TEXT = 114;
	public const PLAY_C_SET_TITLES_ANIMATION = 115;
	public const PLAY_C_SOUND = 117;
	public const PLAY_C_STOP_SOUND = 119;
	public const PLAY_C_START_CONFIGURATION = 118;
	public const PLAY_C_SYSTEM_CHAT = 121;
	public const PLAY_C_TAB_LIST = 122;
	public const PLAY_C_TAKE_ITEM_ENTITY = 124;
	public const PLAY_C_TELEPORT_ENTITY = 125;
	public const PLAY_C_UPDATE_ATTRIBUTES = 131;
	public const PLAY_C_CLEAR_DIALOG = 139;
	public const PLAY_C_SHOW_DIALOG = 140;

	public const PLAY_S_ACCEPT_TELEPORTATION = 0;
	public const PLAY_S_ATTACK = 1;
	public const PLAY_S_CHAT_ACK = 6;
	public const PLAY_S_CHAT_COMMAND = 7;
	public const PLAY_S_CHAT_COMMAND_SIGNED = 8;
	public const PLAY_S_CHAT = 9;
	public const PLAY_S_CHAT_SESSION_UPDATE = 10;
	public const PLAY_S_CHUNK_BATCH_RECEIVED = 11;
	public const PLAY_S_CLIENT_COMMAND = 12;
	public const PLAY_S_CLIENT_TICK_END = 13;
	public const PLAY_S_CLIENT_INFORMATION = 14;
	public const PLAY_S_COMMAND_SUGGESTION = 15;
	public const PLAY_S_CONFIGURATION_ACKNOWLEDGED = 16;
	public const PLAY_S_CONTAINER_CLICK = 18;
	public const PLAY_S_CONTAINER_CLOSE = 19;
	public const PLAY_S_CUSTOM_PAYLOAD = 22;
	public const PLAY_S_INTERACT = 26;
	public const PLAY_S_KEEP_ALIVE = 28;
	public const PLAY_S_MOVE_PLAYER_POS = 30;
	public const PLAY_S_MOVE_PLAYER_POS_ROT = 31;
	public const PLAY_S_MOVE_PLAYER_ROT = 32;
	public const PLAY_S_MOVE_PLAYER_STATUS_ONLY = 33;
	public const PLAY_S_PLAYER_ABILITIES = 40;
	public const PLAY_S_PLAYER_ACTION = 41;
	public const PLAY_S_PLAYER_COMMAND = 42;
	public const PLAY_S_PLAYER_INPUT = 43;
	public const PLAY_S_PLAYER_LOADED = 44;
	public const PLAY_S_PONG = 45;
	public const PLAY_S_SET_CARRIED_ITEM = 53;
	public const PLAY_S_SET_CREATIVE_MODE_SLOT = 56;
	public const PLAY_S_SWING = 63;
	public const PLAY_S_USE_ITEM_ON = 66;
	public const PLAY_S_USE_ITEM = 67;
	public const PLAY_S_CUSTOM_CLICK_ACTION = 68;
}
