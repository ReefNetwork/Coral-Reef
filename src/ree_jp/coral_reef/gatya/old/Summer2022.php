<?php
/*
 *  CCCCC                        lll RRRRRR                 fff
 * CC    C  oooo  rr rr    aa aa lll RR   RR   eee    eee  ff
 * CC      oo  oo rrr  r  aa aaa lll RRRRRR  ee   e ee   e ffff
 * CC    C oo  oo rr     aa  aaa lll RR  RR  eeeee  eeeee  ff
 *  CCCCC   oooo  rr      aaa aa lll RR   RR  eeeee  eeeee ff
 *
 * Copyright (c) 2021-2023. Ree-jp(https://ree-jp.net)
 */

namespace ree_jp\coral_reef\gatya\old;

use pocketmine\item\PotionType;
use pocketmine\item\VanillaItems;
use pocketmine\player\Player;
use pocketmine\Server;
use pocketmine\utils\TextFormat;
use ree_jp\coral_reef\libs\poggit\libasynql\SqlError;
use ree_jp\coral_reef\gatya\GatyaManager;
use ree_jp\coral_reef\gatya\items\event\Summer2022ReefItems;
use ree_jp\coral_reef\gatya\items\RareItems;
use ree_jp\coral_reef\gatya\items\SuperItems;
use ree_jp\coral_reef\sql\mysql\SQLRepository;
use ree_jp\coral_reef\sql\SQLConst;

class Summer2022
{
    static function gatya(SQLRepository $repo, Player $p, int $number = 1): void
    {
        if ($number <= 0) return;
        $xuid = $p->getXuid();
        $repo->getLog($xuid, SQLConst::LOG_GATYA_SUMMER_2022, function (array $rows) use ($repo, $number, $p, $xuid) {
            $isFirst = true;

            $count = 1;
            $limit = false;
            while ($resultLog = array_shift($rows)) {
                $count++;
                if ($count >= 200) {
                    $limit = true;
                }
                if ($resultLog["subtype"] === "reef_rare") {
                    $isFirst = false;
                    break;
                }
            }

            if ($number > 1) { // ガチャの処理が終了後に実行するClosure
                $func = function () use ($repo, $number, $p) {
                    self::gatya($repo, $p, --$number);
                };
            } else $func = null;

            $firstRand = mt_rand(1, 1000);

            switch (true) {
                case $limit || ($firstRand <= 10) || ($isFirst && ($firstRand <= 20)): // 1% (まだ1回も引いてない人は2%0)
                    switch (mt_rand(1, 10)) {
                        case 1:
                        case 2:
                        case 3:
                            $item = Summer2022ReefItems::getItem($xuid, Summer2022ReefItems::PICKAXE);
                            break;
                        case 4:
                        case 5:
                        case 6:
                            $item = Summer2022ReefItems::getItem($xuid, Summer2022ReefItems::SHOVEL);
                            break;
                        case 7:
                        case 8:
                        case 9:
                            $item = Summer2022ReefItems::getItem($xuid, Summer2022ReefItems::AXE);
                            break;
                        case 10:
                            $item = Summer2022ReefItems::getItem($xuid, Summer2022ReefItems::HOE);
                            break;
                        default:
                            $p->sendMessage("エラーが発生しました");
                            return;
                    }
                    $percent = $isFirst ? "2" : "1";
                    GatyaManager::gatyaProcess($repo, SQLConst::LOG_GATYA_SUMMER_2022, $p, SQLConst::TICKETS_SUMMER_2022, 1, $item,
                        "reef_rare", TextFormat::GREEN . "REEFレア" . TextFormat::DARK_GRAY . "[$percent %]" . TextFormat::RESET, true, $func);
                    break;

                case $firstRand <= (10 + 150):// 15%
                    switch (mt_rand(1, 2)) {
                        case 1:
                            $item = SuperItems::getItem($xuid, SuperItems::PICKAXE);
                            break;
                        case 2:
                            $item = SuperItems::getItem($xuid, SuperItems::SHOVEL);
                            break;
                        default:
                            $p->sendMessage("エラーが発生しました");
                            return;
                    }
                    GatyaManager::gatyaProcess($repo, SQLConst::LOG_GATYA_SUMMER_2022, $p, SQLConst::TICKETS_SUMMER_2022, 1, $item,
                        "super_rare", TextFormat::BLUE . "スーパーレア" . TextFormat::DARK_GRAY . "[15%]" . TextFormat::RESET, false, $func);
                    break;

                case $firstRand <= (160 + 350):// 35%
                    switch (mt_rand(1, 2)) {
                        case 1:
                            $item = RareItems::getItem($xuid, RareItems::PICKAXE);
                            break;
                        case 2:
                            $item = RareItems::getItem($xuid, RareItems::SHOVEL);
                            break;
                        default:
                            $p->sendMessage("エラーが発生しました");
                            return;
                    }
                    GatyaManager::gatyaProcess($repo, SQLConst::LOG_GATYA_SUMMER_2022, $p, SQLConst::TICKETS_SUMMER_2022, 1, $item,
                        "rare", TextFormat::AQUA . "レア" . TextFormat::DARK_GRAY . "[35%]" . TextFormat::RESET, false, $func);
                    break;

                default:
                    $items = [VanillaItems::POTION()->setType(PotionType::WATER())->setCount(1), VanillaItems::STEAK()->setCount(4),
                        VanillaItems::APPLE()->setCount(8), VanillaItems::SWEET_BERRIES()->setCount(4), VanillaItems::GOLDEN_APPLE()];
                    GatyaManager::gatyaProcess($repo, SQLConst::LOG_GATYA_SUMMER_2022, $p, SQLConst::TICKETS_SUMMER_2022, 1,
                        $items[array_rand($items)],
                        "normal", TextFormat::GOLD . "ノーマル" . TextFormat::DARK_GRAY . "[50%]" . TextFormat::RESET, false, $func);
                    break;
            }
        }, function (SqlError $error) use ($p) {
            $p->sendMessage("エラーが発生しました");
            Server::getInstance()->getLogger()->error("[Summer2022GatyaCheckLimit] " . $p->getName() . "さんの処理中に" . $error->getErrorMessage());
        });
    }
}
