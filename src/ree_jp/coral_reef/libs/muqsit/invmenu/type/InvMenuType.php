<?php

declare(strict_types=1);

namespace ree_jp\coral_reef\libs\muqsit\invmenu\type;

use ree_jp\coral_reef\libs\muqsit\invmenu\InvMenu;
use ree_jp\coral_reef\libs\muqsit\invmenu\type\graphic\InvMenuGraphic;
use pocketmine\inventory\Inventory;
use pocketmine\player\Player;

interface InvMenuType{

	public function createGraphic(InvMenu $menu, Player $player) : ?InvMenuGraphic;

	public function createInventory() : Inventory;
}