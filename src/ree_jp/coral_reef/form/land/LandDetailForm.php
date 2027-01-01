<?php
/*
 *  CCCCC                        lll RRRRRR                 fff
 * CC    C  oooo  rr rr    aa aa lll RR   RR   eee    eee  ff
 * CC      oo  oo rrr  r  aa aaa lll RRRRRR  ee   e ee   e ffff
 * CC    C oo  oo rr     aa  aaa lll RR  RR  eeeee  eeeee  ff
 *  CCCCC   oooo  rr      aaa aa lll RR   RR  eeeee  eeeee ff
 *
 * Copyright (c) 2022. Ree-jp(https://ree-jp.net)
 */

namespace ree_jp\coral_reef\form\land;

use bbo51dog\bboform\element\ClosureButton;
use bbo51dog\bboform\form\ModalForm;
use bbo51dog\bboform\form\SimpleForm;
use Generator;
use pocketmine\player\Player;
use pocketmine\utils\TextFormat;
use ree_jp\coral_reef\account\AccountStore;
use ree_jp\coral_reef\CoralReefPlugin;
use ree_jp\coral_reef\land\LandData;
use ree_jp\coral_reef\land\LandService;
use ree_jp\coral_reef\session\SessionData;
use ree_jp\coral_reef\sql\repo\SessionRepository;
use ree_jp\coral_reef\sql\RepositoryPool;
use ree_jp\coral_reef\StoreHouse;
use ree_jp\coral_reef\libs\SOFe\AwaitGenerator\Await;

class LandDetailForm
{
    static function sendForm(RepositoryPool $pool, StoreHouse $store, LandData $land, Player $p): void
    {
        Await::f2c(function () use ($pool, $store, $land, $p): Generator {
            /** @var SessionRepository $repo */
            $repo = $pool->get(SessionRepository::class);
            /** @var AccountStore $accountStore */
            $accountStore = $store->get(AccountStore::class);

            $session = yield from $repo->getRecentSession($land->xuid);
            if (!$p->isOnline()) return;

            if ($session instanceof SessionData) {
                $logoutIntervalDay = floor((time() - $session->joinTime) / (60 * 60 * 24)) . "日前";
            } else {
                $logoutIntervalDay = "不明";
            }

            $ownerName = $accountStore->getUserName($land->xuid);
            $aabb = $land->aabb;
            $space = (($aabb->maxX - $aabb->minX) + 1) * (($aabb->maxZ - $aabb->minZ) + 1);
            $form = (new SimpleForm())
                ->setTitle("Land -> Details")
                ->setText("土地保護の名前: $land->name\n所有者: $ownerName(直近ログイン$logoutIntervalDay)\nワールド: $land->level\n" .
                    "X座標: $aabb->minX - $aabb->maxX\nZ座標: $aabb->minZ - $aabb->maxZ\n大きさ: $space ブロック");

            if ($land->xuid === $p->getXuid()) {
                $form->addElements(
                    new ClosureButton(
                        "土地保護を共有する", null,
                        function (Player $p) use ($store, $pool, $land) {
                            LandShareForm::sendForm($pool, $store, $land, $p);
                        }
                    ),
                    new ClosureButton(
                        "土地を削除する", null,
                        function (Player $p) use ($store, $pool, $land) {
                            self::sendLandDeleteConfirmForm($pool, $store, $p, $land, TextFormat::RED . "本当に削除しますか?");
                        }
                    )
                );
            } elseif ($land->xuid != 0 && self::isLandTakeOverEnabled()) {
                $form->addElement(new ClosureButton("土地を削除する\n所有者が30日間ログインしていない場合、土地を奪うことができます", null,
                    function () use ($pool, $store, $p, $land) {
                        self::sendLandTakeForm($pool, $store, $p, $land);
                    }
                ));
            }
            $p->sendForm($form);
        });
    }

    private static function sendLandDeleteConfirmForm(RepositoryPool $pool, StoreHouse $store, Player $p, LandData $land,
                                                      string         $confirmMessage): void
    {
        $form = new ModalForm(
            new ClosureButton(
                "はい", null,
                function (Player $p) use ($pool, $store, $land) {
                    LandService::deleteLand($pool, $store, $land, $p);
                },
            ),
            new ClosureButton(
                "いいえ", null,
                function (Player $p) use ($pool, $store, $land) {
                    self::sendForm($pool, $store, $land, $p);
                },
            ),
        );
        $form->setTitle("LandDelete -> Confirm")->setText($confirmMessage);
        $p->sendForm($form);
    }

    /**
     * 土地の奪取（所有者が30日以上ログインしていない土地を他プレイヤーが削除できる機能）が有効か。
     * plugin_data/CoralReef/config.yml の land_take_over で切り替える。未設定なら従来どおり有効。
     */
    static function isLandTakeOverEnabled(): bool
    {
        return (bool)CoralReefPlugin::$plugin->getConfig()->get("land_take_over", true);
    }

    private static function sendLandTakeForm(RepositoryPool $pool, StoreHouse $store, Player $p, LandData $land): void
    {
        if (!self::isLandTakeOverEnabled()) {
            $p->sendMessage("この機能は現在利用できません");
            return;
        }

        /** @var AccountStore $accountStore */
        $accountStore = $store->get(AccountStore::class);

        $user = $accountStore->getUser($p->getXuid());
        if ($user->level < 30) {
            $p->sendMessage("30レベル未満は土地を奪うことができません");
            return;
        }

        Await::f2c(function () use ($land, $store, $p, $pool): Generator {
            /** @var SessionRepository $repo */
            $repo = $pool->get(SessionRepository::class);
            /** @var SessionData $session */
            $session = yield from $repo->getRecentSession($land->xuid);
            if (!$p->isOnline()) return;

            if ($session instanceof SessionData) {
                $logoutIntervalDay = floor((time() - $session->joinTime) / (60 * 60 * 24));
            } else {
                $logoutIntervalDay = 99999;
            }
            if ($logoutIntervalDay >= 30) {
                self::sendLandDeleteConfirmForm($pool, $store, $p, $land, "ランクが30以上かつ、この土地の所有者が30日以上ログインしていないため" .
                    "この土地の所有者に変わって土地保護を削除することができます\n" . TextFormat::RED . "自分でその土地を使わない場合はむやみやたらにこの機能を使用しないでください\n" .
                    "この機能の不適切な使用が確認された場合、" . TextFormat::RED . "BAN" . TextFormat::RESET . "される可能性があります\n本当に削除しますか?");
            } else {
                $remainder = 30 - $logoutIntervalDay;
                $p->sendMessage("この土地の所有者の直近ログインは$logoutIntervalDay 日前です\n土地が奪えるようになるまであと$remainder 日です");
            }
        });
    }
}