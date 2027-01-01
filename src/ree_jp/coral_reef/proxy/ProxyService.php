<?php
/*
 *  CCCCC                        lll RRRRRR                 fff
 * CC    C  oooo  rr rr    aa aa lll RR   RR   eee    eee  ff
 * CC      oo  oo rrr  r  aa aaa lll RRRRRR  ee   e ee   e ffff
 * CC    C oo  oo rr     aa  aaa lll RR  RR  eeeee  eeeee  ff
 *  CCCCC   oooo  rr      aaa aa lll RR   RR  eeeee  eeeee ff
 *
 * Copyright (c) 2021-2021. Ree-jp(https://ree-jp.net)
 */

namespace ree_jp\coral_reef\proxy;

use pocketmine\network\mcpe\protocol\TransferPacket;
use pocketmine\player\Player;
use pocketmine\scheduler\ClosureTask;
use pocketmine\world\Position;
use ree_jp\coral_reef\account\AccountStore;
use ree_jp\coral_reef\account\KVConst;
use ree_jp\coral_reef\CoralReefPlugin;
use ree_jp\coral_reef\sql\RepositoryPool;
use ree_jp\coral_reef\StoreHouse;
use ree_jp\coral_reef\libs\SOFe\AwaitGenerator\Await;

class ProxyService
{
    static function teleportReserve(Player $p): bool
    {
        /** @var AccountStore $store */
        $store = StoreHouse::$instance->get(AccountStore::class);
        $pos = $store->getValue($p->getXuid(), KVConst::TELEPORT_RESERVE);
        if ($pos instanceof Position) {
            $p->teleport($pos);
            return true;
        }
        return false;
    }

    static function transferServerWithSave(RepositoryPool $pool, Player $p, string $server): void
    {
        /** @var AccountStore $store */
        $store = StoreHouse::$instance->get(AccountStore::class);
        $store->setValue($p->getXuid(), "wait_action");
        $p->setNoClientPredictions();
        $p->sendMessage("サーバー移動の準備中です...");

        $user = $store->getUser($p->getXuid());
        Await::g2c($user->save($pool, $p), function () use ($server, $p, $store): void {
            self::transferServer($store, $p, $server);
        });
    }

    static private function transferServer(AccountStore $store, Player $p, string $address): void
    {
        $pk = new TransferPacket();
        $pk->address = $address;
        // 5.53 added a typed `reloadWorld` property with no default; leaving it uninitialised
        // throws in encodePayload() and the transfer packet never leaves the server.
        $pk->reloadWorld = false;
        $p->sendMessage("サーバーを移動しています");
        $p->getNetworkSession()->sendDataPacket($pk);
        CoralReefPlugin::$plugin->getScheduler()->scheduleDelayedTask(new ClosureTask(
            function () use ($store, $p): void {
                if ($p->isClosed()) return;
                $xuid = $p->getXuid();
                $store->setValue($xuid, "transfer_server", 0);
                $store->setValue($xuid, "wait_action", 0);
                $p->setNoClientPredictions(false);
                $p->sendMessage("サーバーを移動出来ませんでした");
            }
        ), 20 * 3);
    }
}
