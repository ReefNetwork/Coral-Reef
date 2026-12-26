<?php

declare(strict_types=1);

namespace ree_jp\coral_reef\libs\muqsit\invmenu\type\util\builder;

use ree_jp\coral_reef\libs\muqsit\invmenu\type\InvMenuType;

interface InvMenuTypeBuilder{

	public function build() : InvMenuType;
}