<?php

declare(strict_types=1);

namespace ree_jp\coral_reef\libs\muqsit\invmenu\session;

use ree_jp\coral_reef\libs\muqsit\invmenu\InvMenu;
use ree_jp\coral_reef\libs\muqsit\invmenu\type\graphic\InvMenuGraphic;

final class InvMenuInfo{

	public function __construct(
		readonly public InvMenu $menu,
		readonly public InvMenuGraphic $graphic,
		readonly public ?string $graphic_name
	){}
}