<?php

declare(strict_types=1);

namespace ree_jp\coral_reef\libs\muqsit\invmenu\session\network\handler;

use Closure;
use ree_jp\coral_reef\libs\muqsit\invmenu\session\network\NetworkStackLatencyEntry;

interface PlayerNetworkHandler{

	public function createNetworkStackLatencyEntry(Closure $then) : NetworkStackLatencyEntry;
}