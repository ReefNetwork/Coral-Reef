<?php

declare(strict_types=1);

namespace ree_jp\coral_reef\libs\muqsit\invmenu\type\graphic\network;

use ree_jp\coral_reef\libs\muqsit\invmenu\session\InvMenuInfo;
use ree_jp\coral_reef\libs\muqsit\invmenu\session\PlayerSession;
use pocketmine\network\mcpe\protocol\ContainerOpenPacket;

interface InvMenuGraphicNetworkTranslator{

	public function translate(PlayerSession $session, InvMenuInfo $current, ContainerOpenPacket $packet) : void;
}