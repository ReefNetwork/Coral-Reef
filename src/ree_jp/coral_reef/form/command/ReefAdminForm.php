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

namespace ree_jp\coral_reef\form\command;

use bbo51dog\bboform\element\ClosureButton;
use bbo51dog\bboform\element\Input;
use bbo51dog\bboform\element\Label;
use bbo51dog\bboform\element\StepSlider;
use bbo51dog\bboform\form\ClosureCustomForm;
use bbo51dog\bboform\form\ModalForm;
use bbo51dog\bboform\form\SimpleForm;
use pocketmine\player\GameMode;
use pocketmine\player\Player;
use pocketmine\Server;
use pocketmine\world\Position;
use ree_jp\coral_reef\account\AccountService;
use ree_jp\coral_reef\account\AccountStore;
use ree_jp\coral_reef\account\UserAccount;
use ree_jp\coral_reef\CoralReefPlugin;
use ree_jp\coral_reef\land\LandData;
use ree_jp\coral_reef\land\LandService;
use ree_jp\coral_reef\land\LandStore;
use ree_jp\coral_reef\money\MoneyService;
use ree_jp\coral_reef\sql\mysql\SQLRepository;
use ree_jp\coral_reef\sql\RepositoryPool;
use ree_jp\coral_reef\StoreHouse;

class ReefAdminForm
{
    private const LAND_LIST_LIMIT = 30;
    private const PLAYER_LIST_LIMIT = 50;

    /**
     * 管理画面のトップ
     */
    static function sendForm(RepositoryPool $pool, StoreHouse $store, Player $p): void
    {
        /** @var AccountStore $accountStore */
        $accountStore = $store->get(AccountStore::class);
        /** @var LandStore $landStore */
        $landStore = $store->get(LandStore::class);

        $online = Server::getInstance()->getOnlinePlayers();
        $landCount = 0;
        foreach ($landStore->lands as $lands) {
            $landCount += count($lands);
        }
        $self = $accountStore->getUser($p->getXuid());

        $text = "§lサーバー管理ツール§r\n"
            . "オンライン: §a" . count($online) . "人§r / 土地保護: §a" . $landCount . "件§r\n";
        if ($self instanceof UserAccount) {
            $text .= "あなた: " . $self->name . " (Lv." . $self->level . ")\n";
        }
        $text .= "\n§7何を管理するか選んでください§r";

        $p->sendForm((new SimpleForm())
            ->setTitle("Admin")
            ->setText($text)
            ->addElements(
                new ClosureButton("オンラインプレイヤー (" . count($online) . "人)", null, function (Player $p) use ($pool, $store): void {
                    self::sendOnlineListForm($pool, $store, $p);
                }),
                new ClosureButton("プレイヤーを検索", null, function (Player $p) use ($pool, $store): void {
                    self::sendSearchForm($pool, $store, $p);
                }),
                new ClosureButton("土地保護を検索", null, function (Player $p) use ($pool, $store): void {
                    self::sendLandSearchForm($pool, $store, $p);
                }),
                new ClosureButton("全体アナウンス", null, function (Player $p) use ($pool, $store): void {
                    self::sendBroadcastForm($pool, $store, $p);
                }),
                new ClosureButton("サーバー情報", null, function (Player $p) use ($pool, $store): void {
                    self::sendServerInfoForm($pool, $store, $p);
                }),
                new ClosureButton("OP一覧", null, function (Player $p) use ($pool, $store): void {
                    self::sendOpListForm($pool, $store, $p);
                }),
            ));
    }

    /**
     * 名前からプレイヤーを探して管理画面を開く（コマンド引数用）
     */
    static function sendUserFormByName(RepositoryPool $pool, StoreHouse $store, Player $p, string $name): bool
    {
        $xuid = self::findXuid($store, $name);
        if ($xuid === null) {
            return false;
        }
        self::sendUserAdminForm($pool, $store, $p, $xuid);
        return true;
    }

    /**
     * オンライン/オフライン問わず名前からXUIDを引く
     */
    private static function findXuid(StoreHouse $store, string $name): ?string
    {
        /** @var AccountStore $accountStore */
        $accountStore = $store->get(AccountStore::class);

        $name = trim($name);
        if ($name === "") return null;

        $xuid = $accountStore->getXuid($name);
        if ($xuid !== null) return $xuid;

        foreach (Server::getInstance()->getOnlinePlayers() as $onlinePlayer) {
            if (strcasecmp($onlinePlayer->getName(), $name) === 0) {
                return $onlinePlayer->getXuid();
            }
        }
        $prefix = Server::getInstance()->getPlayerByPrefix($name);
        if ($prefix instanceof Player) return $prefix->getXuid();
        return null;
    }

    private static function sendOnlineListForm(RepositoryPool $pool, StoreHouse $store, Player $p): void
    {
        /** @var AccountStore $accountStore */
        $accountStore = $store->get(AccountStore::class);

        $form = (new SimpleForm())
            ->setTitle("Admin -> Online")
            ->setText("オンラインのプレイヤー");
        $count = 0;
        foreach (Server::getInstance()->getOnlinePlayers() as $onlinePlayer) {
            if (!$onlinePlayer instanceof Player) continue;
            $count++;
            if ($count > self::PLAYER_LIST_LIMIT) break;
            $user = $accountStore->getUser($onlinePlayer->getXuid());
            $label = $onlinePlayer->getName() . ($user instanceof UserAccount ? " (Lv." . $user->level . ")" : "");
            $xuid = $onlinePlayer->getXuid();
            $form->addElement(new ClosureButton(
                $label, null,
                function (Player $p) use ($pool, $store, $xuid): void {
                    self::sendUserAdminForm($pool, $store, $p, $xuid);
                }
            ));
        }
        $form->addElement(new ClosureButton("戻る", null, function (Player $p) use ($pool, $store): void {
            self::sendForm($pool, $store, $p);
        }));
        $p->sendForm($form);
    }

    private static function sendSearchForm(RepositoryPool $pool, StoreHouse $store, Player $p): void
    {
        $nameInput = new Input("プレイヤー名", "名前を入力");
        $form = (new ClosureCustomForm(function (Player $p) use ($pool, $store, $nameInput): void {
            $name = trim($nameInput->getValue());
            if ($name === "") {
                $p->sendMessage("§c名前を入力してください");
                return;
            }
            $xuid = self::findXuid($store, $name);
            if ($xuid === null) {
                $p->sendMessage("§c{$name} さんは見つかりませんでした");
                self::sendSearchForm($pool, $store, $p);
                return;
            }
            self::sendUserAdminForm($pool, $store, $p, $xuid);
        }))
            ->setTitle("Admin -> Search")
            ->addElements(
                new Label("オンライン・オフラインどちらのプレイヤーも検索できます"),
                $nameInput
            );
        $p->sendForm($form);
    }

    /**
     * プレイヤー1人の管理画面
     */
    private static function sendUserAdminForm(RepositoryPool $pool, StoreHouse $store, Player $p, string $xuid): void
    {
        /** @var AccountStore $accountStore */
        $accountStore = $store->get(AccountStore::class);
        /** @var LandStore $landStore */
        $landStore = $store->get(LandStore::class);

        $name = $accountStore->getUserName($xuid);
        $target = AccountService::getPlayerByXuid($xuid);
        if ($target instanceof Player) $name = $target->getName();
        if ($name === "") $name = $xuid;

        $user = $accountStore->getUser($xuid);
        $lands = LandService::getMyLand($landStore, $xuid);
        $isOp = Server::getInstance()->isOp($name);

        $text = "§l{$name}§r さんの管理画面\n"
            . "状態: " . ($target instanceof Player ? "§aオンライン" : "§7オフライン") . "§r\n"
            . "XUID: §7{$xuid}§r\n";
        if ($user instanceof UserAccount) {
            $text .= "レベル: Lv.{$user->level} (経験値 {$user->experience} / 次まで {$user->necessaryExperience})\n";
        } else {
            $text .= "レベル: §7オフラインのため取得できません§r\n";
        }
        $text .= "土地保護: " . count($lands) . "件\n";
        $text .= "権限: " . ($isOp ? "§cOP" : "§7一般") . "§r";

        /** @var SQLRepository $sqlRepo */
        $sqlRepo = $pool->get(SQLRepository::class);
        MoneyService::getMoney($sqlRepo, $xuid, function ($money) use ($pool, $store, $p, $xuid, $name, $target, $user, $lands, $isOp, $text): void {
            if (!$p->isOnline()) return;
            $money = intval($money);

            $form = (new SimpleForm())
                ->setTitle("Admin -> User")
                ->setText($text . "\n所持金: §6" . number_format($money) . "円§r (" . MoneyService::moneyFormat($money) . ")\n\n§7何をしますか？§r");

            if ($user instanceof UserAccount) {
                $form->addElement(new ClosureButton("経験値を変更", null, function (Player $p) use ($pool, $store, $xuid): void {
                    self::sendExpAdminForm($pool, $store, $p, $xuid);
                }));
            }
            $form->addElement(new ClosureButton("所持金を変更", null, function (Player $p) use ($pool, $store, $xuid): void {
                self::sendMoneyAdminForm($pool, $store, $p, $xuid);
            }));
            $form->addElement(new ClosureButton("土地保護を管理 (" . count($lands) . "件)", null, function (Player $p) use ($pool, $store, $xuid): void {
                self::sendLandAdminForm($pool, $store, $p, $xuid);
            }));

            if ($target instanceof Player) {
                $form->addElement(new ClosureButton("テレポート", null, function (Player $p) use ($pool, $store, $xuid): void {
                    self::sendTeleportAdminForm($pool, $store, $p, $xuid);
                }));
                $form->addElement(new ClosureButton("体力・満腹度を回復", null, function (Player $p) use ($pool, $store, $xuid, $name): void {
                    $target = AccountService::getPlayerByXuid($xuid);
                    if (!$target instanceof Player || !$target->isOnline()) {
                        $p->sendMessage("§c{$name} さんはオフラインです");
                        return;
                    }
                    $target->setHealth($target->getMaxHealth());
                    $target->getHungerManager()->setFood($target->getHungerManager()->getMaxFood());
                    $target->getHungerManager()->setSaturation(20);
                    $target->sendMessage("§a" . $p->getName() . "さんによって体力と満腹度が回復されました");
                    $p->sendMessage("{$name} さんの体力と満腹度を回復しました");
                    self::sendUserAdminForm($pool, $store, $p, $xuid);
                }));
                $form->addElement(new ClosureButton("ゲームモードを変更", null, function (Player $p) use ($pool, $store, $xuid): void {
                    self::sendGamemodeForm($pool, $store, $p, $xuid);
                }));
                $form->addElement(new ClosureButton("メッセージを送る", null, function (Player $p) use ($pool, $store, $xuid): void {
                    self::sendMessageAdminForm($pool, $store, $p, $xuid);
                }));
                $form->addElement(new ClosureButton("キック", null, function (Player $p) use ($pool, $store, $xuid): void {
                    self::sendKickAdminForm($pool, $store, $p, $xuid);
                }));
            }

            $form->addElement(new ClosureButton($isOp ? "OP権限を剥奪" : "OP権限を付与", null, function (Player $p) use ($pool, $store, $xuid, $name, $isOp): void {
                $action = $isOp ? "剥奪" : "付与";
                $p->sendForm((new ModalForm(
                    new ClosureButton("はい", null, function (Player $p) use ($pool, $store, $xuid, $name, $isOp): void {
                        if ($isOp) {
                            Server::getInstance()->removeOp($name);
                        } else {
                            Server::getInstance()->addOp($name);
                        }
                        $p->sendMessage("{$name} さんのOP権限を" . ($isOp ? "剥奪" : "付与") . "しました");
                        self::sendUserAdminForm($pool, $store, $p, $xuid);
                    }),
                    new ClosureButton("いいえ", null, function (Player $p) use ($pool, $store, $xuid): void {
                        self::sendUserAdminForm($pool, $store, $p, $xuid);
                    })
                ))
                    ->setTitle("Admin -> OP")
                    ->setText("{$name} さんのOP権限を{$action}しますか？")
                );
            }));
            $form->addElement(new ClosureButton("戻る", null, function (Player $p) use ($pool, $store): void {
                self::sendForm($pool, $store, $p);
            }));
            $p->sendForm($form);
        });
    }

    // ---------------------------------------------------------------- 経験値

    private static function sendExpAdminForm(RepositoryPool $pool, StoreHouse $store, Player $p, string $xuid): void
    {
        $user = self::getUser($store, $xuid);
        if (!$user instanceof UserAccount) {
            $p->sendMessage("§cオンラインのプレイヤーのみ経験値を変更できます");
            return;
        }

        $p->sendForm((new SimpleForm())
            ->setTitle("Admin -> Exp")
            ->setText("§l{$user->name}§r さんの経験値\n現在: {$user->experience} (Lv.{$user->level} / 次まで {$user->necessaryExperience})")
            ->addElements(
                new ClosureButton("経験値を設定", null, function (Player $p) use ($pool, $store, $xuid, $user): void {
                    $input = new Input("新しい経験値", "0以上の整数", (string)$user->experience);
                    $p->sendForm((new ClosureCustomForm(function (Player $p) use ($pool, $store, $xuid, $input): void {
                        $exp = filter_var(trim($input->getValue()), FILTER_VALIDATE_INT, ['options' => ['min_range' => 0]]);
                        if ($exp === false) {
                            $p->sendMessage("§c無効な値です（0以上の整数を入力してください）");
                            return;
                        }
                        $user = self::getUser($store, $xuid);
                        if (!$user instanceof UserAccount) {
                            $p->sendMessage("§c対象がオフラインになりました");
                            return;
                        }
                        $user->setXp($exp);
                        $p->sendMessage($user->name . "さんの経験値を" . $exp . "に設定しました");
                        $target = AccountService::getPlayerByXuid($xuid);
                        if ($target instanceof Player) {
                            $target->sendMessage("経験値が" . $p->getName() . "さんによって" . $exp . "に設定されました");
                        }
                        self::sendExpAdminForm($pool, $store, $p, $xuid);
                    }))
                        ->setTitle("Admin -> Exp -> Set")
                        ->addElements(new Label($user->name . "さんの経験値を設定"), $input));
                }),
                new ClosureButton("経験値を加算", null, function (Player $p) use ($pool, $store, $xuid): void {
                    self::sendExpChangeForm($pool, $store, $p, $xuid, true);
                }),
                new ClosureButton("経験値を減算", null, function (Player $p) use ($pool, $store, $xuid): void {
                    self::sendExpChangeForm($pool, $store, $p, $xuid, false);
                }),
                new ClosureButton("戻る", null, function (Player $p) use ($pool, $store, $xuid): void {
                    self::sendUserAdminForm($pool, $store, $p, $xuid);
                }),
            ));
    }

    private static function sendExpChangeForm(RepositoryPool $pool, StoreHouse $store, Player $p, string $xuid, bool $plus): void
    {
        $user = self::getUser($store, $xuid);
        if (!$user instanceof UserAccount) {
            $p->sendMessage("§cオンラインのプレイヤーのみ経験値を変更できます");
            return;
        }
        $title = $plus ? "加算" : "減算";
        $input = new Input($title . "する経験値", "正の整数", "1000");
        $p->sendForm((new ClosureCustomForm(function (Player $p) use ($pool, $store, $xuid, $input, $plus, $title): void {
            $amount = filter_var(trim($input->getValue()), FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
            if ($amount === false) {
                $p->sendMessage("§c無効な値です（1以上の整数を入力してください）");
                return;
            }
            $user = self::getUser($store, $xuid);
            if (!$user instanceof UserAccount) {
                $p->sendMessage("§c対象がオフラインになりました");
                return;
            }
            $after = $plus ? $user->experience + $amount : max(0, $user->experience - $amount);
            $user->setXp($after);
            $p->sendMessage($user->name . "さんの経験値を{$amount}{$title}し、{$after}にしました");
            $target = AccountService::getPlayerByXuid($xuid);
            if ($target instanceof Player) {
                $target->sendMessage("経験値が" . $p->getName() . "さんによって{$amount}{$title}されました");
            }
            self::sendExpAdminForm($pool, $store, $p, $xuid);
        }))
            ->setTitle("Admin -> Exp -> " . $title)
            ->addElements(new Label($user->name . "さんの経験値を{$title}します"), $input));
    }

    // ---------------------------------------------------------------- 所持金

    private static function sendMoneyAdminForm(RepositoryPool $pool, StoreHouse $store, Player $p, string $xuid): void
    {
        /** @var AccountStore $accountStore */
        $accountStore = $store->get(AccountStore::class);
        $name = $accountStore->getUserName($xuid);
        if ($name === "") $name = $xuid;
        /** @var SQLRepository $sqlRepo */
        $sqlRepo = $pool->get(SQLRepository::class);

        MoneyService::getMoney($sqlRepo, $xuid, function ($money) use ($pool, $store, $p, $xuid, $name, $sqlRepo): void {
            if (!$p->isOnline()) return;
            $money = intval($money);
            $p->sendForm((new SimpleForm())
                ->setTitle("Admin -> Money")
                ->setText("§l{$name}§r さんの所持金\n現在: §6" . number_format($money) . "円§r (" . MoneyService::moneyFormat($money) . ")")
                ->addElements(
                    new ClosureButton("お金を追加", null, function (Player $p) use ($pool, $store, $xuid, $sqlRepo, $money): void {
                        self::sendMoneyChangeForm($pool, $store, $p, $xuid, $sqlRepo, $money, 1);
                    }),
                    new ClosureButton("お金を減らす", null, function (Player $p) use ($pool, $store, $xuid, $sqlRepo, $money): void {
                        self::sendMoneyChangeForm($pool, $store, $p, $xuid, $sqlRepo, $money, -1);
                    }),
                    new ClosureButton("所持金を設定", null, function (Player $p) use ($pool, $store, $xuid, $sqlRepo, $money): void {
                        self::sendMoneyChangeForm($pool, $store, $p, $xuid, $sqlRepo, $money, 0);
                    }),
                    new ClosureButton("戻る", null, function (Player $p) use ($pool, $store, $xuid): void {
                        self::sendUserAdminForm($pool, $store, $p, $xuid);
                    }),
                ));
        });
    }

    private static function sendMoneyChangeForm(RepositoryPool $pool, StoreHouse $store, Player $p, string $xuid, SQLRepository $sqlRepo, int $current, int $mode): void
    {
        $title = match ($mode) {
            1 => "追加",
            -1 => "減算",
            default => "設定",
        };
        $input = new Input($mode === 0 ? "新しい所持金" : $title . "する金額", "数字", $mode === 0 ? (string)$current : "1000");
        $p->sendForm((new ClosureCustomForm(function (Player $p) use ($pool, $store, $xuid, $sqlRepo, $input, $mode, $title): void {
            $amount = filter_var(trim($input->getValue()), FILTER_VALIDATE_INT, ['options' => ['min_range' => 0]]);
            if ($amount === false) {
                $p->sendMessage("§c無効な値です（0以上の整数を入力してください）");
                return;
            }
            /** @var AccountStore $accountStore */
            $accountStore = $store->get(AccountStore::class);
            $name = $accountStore->getUserName($xuid);
            if ($name === "") $name = $xuid;

            // 最新の所持金を取り直してから差分を書き込む
            MoneyService::getMoney($sqlRepo, $xuid, function ($now) use ($pool, $store, $p, $xuid, $name, $sqlRepo, $amount, $mode, $title): void {
                if (!$p->isOnline()) return;
                $now = intval($now);
                if ($mode === 1) {
                    $delta = $amount;
                    $after = $now + $delta;
                } elseif ($mode === -1) {
                    if ($amount > $now) {
                        $p->sendMessage("§c所持金が足りません（現在 " . number_format($now) . "円）");
                        return;
                    }
                    $delta = -$amount;
                    $after = $now + $delta;
                } else {
                    $delta = $amount - $now;
                    $after = $amount;
                }
                if ($delta !== 0) {
                    MoneyService::addMoney($sqlRepo, $xuid, $delta, true);
                }
                $p->sendMessage("{$name}さんの所持金を{$title}しました: " . number_format($now) . "円 -> " . number_format($after) . "円");
                $target = AccountService::getPlayerByXuid($xuid);
                if ($target instanceof Player) {
                    $target->sendMessage("所持金が" . $p->getName() . "さんによって変更されました");
                }
                self::sendMoneyAdminForm($pool, $store, $p, $xuid);
            });
        }))
            ->setTitle("Admin -> Money -> " . $title)
            ->addElements(new Label("現在: " . number_format($current) . "円"), $input));
    }

    // ---------------------------------------------------------------- 土地保護

    private static function sendLandAdminForm(RepositoryPool $pool, StoreHouse $store, Player $p, string $xuid): void
    {
        /** @var AccountStore $accountStore */
        $accountStore = $store->get(AccountStore::class);
        /** @var LandStore $landStore */
        $landStore = $store->get(LandStore::class);

        $name = $accountStore->getUserName($xuid);
        if ($name === "") $name = $xuid;
        $lands = LandService::getMyLand($landStore, $xuid);

        $form = (new SimpleForm())
            ->setTitle("Admin -> Land")
            ->setText("§l{$name}§r さんの土地一覧 (" . count($lands) . "件)");
        foreach ($lands as $land) {
            $size = (($land->aabb->maxX - $land->aabb->minX) + 1) * (($land->aabb->maxZ - $land->aabb->minZ) + 1);
            $form->addElement(new ClosureButton(
                $land->name . " ({$land->level} / {$size}ブロック)", null,
                function (Player $p) use ($pool, $store, $land, $xuid): void {
                    self::sendLandAdminDetailForm($pool, $store, $p, $land, $xuid);
                }));
        }
        $form->addElement(new ClosureButton("戻る", null, function (Player $p) use ($pool, $store, $xuid): void {
            self::sendUserAdminForm($pool, $store, $p, $xuid);
        }));
        $p->sendForm($form);
    }

    private static function sendLandAdminDetailForm(RepositoryPool $pool, StoreHouse $store, Player $p, LandData $land, ?string $xuid = null): void
    {
        /** @var AccountStore $accountStore */
        $accountStore = $store->get(AccountStore::class);

        $ownerXuid = $land->xuid;
        $ownerName = $accountStore->getUserName($ownerXuid);
        if ($ownerName === "") $ownerName = $ownerXuid;
        $aabb = $land->aabb;
        $space = (($aabb->maxX - $aabb->minX) + 1) * (($aabb->maxZ - $aabb->minZ) + 1);

        $text = "§l土地保護§r\n"
            . "名前: {$land->name}\n"
            . "持ち主: {$ownerName}\n"
            . "ワールド: {$land->level}\n"
            . "X座標: {$aabb->minX} - {$aabb->maxX}\n"
            . "Z座標: {$aabb->minZ} - {$aabb->maxZ}\n"
            . "大きさ: {$space} ブロック\n"
            . "共有メンバー: " . count($land->members) . "人";

        $p->sendForm((new SimpleForm())
            ->setTitle("Admin -> Land -> Detail")
            ->setText($text)
            ->addElements(
                new ClosureButton("この土地へテレポート", null, function (Player $p) use ($pool, $store, $land, $xuid): void {
                    $cx = intval(($land->aabb->minX + $land->aabb->maxX) / 2);
                    $cz = intval(($land->aabb->minZ + $land->aabb->maxZ) / 2);
                    $world = Server::getInstance()->getWorldManager()->getWorldByName($land->level);
                    if ($world === null) {
                        $p->sendMessage("§cワールド {$land->level} が見つかりませんでした");
                        return;
                    }
                    $y = $world->getHighestBlockAt($cx, $cz);
                    if ($y === null) $y = 64;
                    $p->teleport(new Position($cx + 0.5, $y + 1, $cz + 0.5, $world));
                    $p->sendMessage("§a{$land->name} へテレポートしました");
                }),
                new ClosureButton("土地を削除", null, function (Player $p) use ($pool, $store, $ownerName, $land, $xuid): void {
                    $p->sendForm((new ModalForm(
                        new ClosureButton("はい", null, function (Player $p) use ($pool, $store, $land, $xuid): void {
                            LandService::deleteLand($pool, $store, $land, $p);
                            if ($xuid !== null) {
                                self::sendLandAdminForm($pool, $store, $p, $xuid);
                            } else {
                                self::sendForm($pool, $store, $p);
                            }
                        }),
                        new ClosureButton("いいえ", null, function (Player $p) use ($pool, $store, $land, $xuid): void {
                            self::sendLandAdminDetailForm($pool, $store, $p, $land, $xuid);
                        })
                    ))
                        ->setTitle("Admin -> Land -> Delete")
                        ->setText($ownerName . "さんの土地「" . $land->name . "」を削除しますか？")
                    );
                }),
                new ClosureButton("戻る", null, function (Player $p) use ($pool, $store, $land, $xuid): void {
                    if ($xuid !== null) {
                        self::sendLandAdminForm($pool, $store, $p, $xuid);
                    } else {
                        self::sendForm($pool, $store, $p);
                    }
                }),
            ));
    }

    private static function sendLandSearchForm(RepositoryPool $pool, StoreHouse $store, Player $p): void
    {
        $queryInput = new Input("土地名 または 持ち主の名前", "検索ワード");
        $p->sendForm((new ClosureCustomForm(function (Player $p) use ($pool, $store, $queryInput): void {
            $query = mb_strtolower(trim($queryInput->getValue()));
            if ($query === "") {
                $p->sendMessage("§c検索ワードを入力してください");
                return;
            }
            /** @var LandStore $landStore */
            $landStore = $store->get(LandStore::class);
            /** @var AccountStore $accountStore */
            $accountStore = $store->get(AccountStore::class);

            $hits = [];
            foreach ($landStore->lands as $lands) {
                foreach ($lands as $land) {
                    $owner = $accountStore->getUserName($land->xuid);
                    if (mb_strpos(mb_strtolower($land->name), $query) !== false || mb_strpos(mb_strtolower($owner), $query) !== false) {
                        $hits[] = [$land, $owner];
                    }
                }
            }
            if (count($hits) === 0) {
                $p->sendMessage("§c一致する土地が見つかりませんでした");
                return;
            }
            $form = (new SimpleForm())
                ->setTitle("Admin -> Land -> Search")
                ->setText("「{$queryInput->getValue()}」の検索結果: " . count($hits) . "件");
            $shown = 0;
            foreach ($hits as [$land, $owner]) {
                $shown++;
                if ($shown > self::LAND_LIST_LIMIT) break;
                $form->addElement(new ClosureButton(
                    $land->name . " / " . ($owner === "" ? $land->xuid : $owner) . " ({$land->level})", null,
                    function (Player $p) use ($pool, $store, $land): void {
                        self::sendLandAdminDetailForm($pool, $store, $p, $land);
                    }));
            }
            if (count($hits) > self::LAND_LIST_LIMIT) {
                $form->addElement(new Label("他 " . (count($hits) - self::LAND_LIST_LIMIT) . "件は省略しました"));
            }
            $form->addElement(new ClosureButton("戻る", null, function (Player $p) use ($pool, $store): void {
                self::sendForm($pool, $store, $p);
            }));
            $p->sendForm($form);
        }))
            ->setTitle("Admin -> Land -> Search")
            ->addElements(new Label("土地名の一部、または持ち主の名前で検索します"), $queryInput));
    }

    // ---------------------------------------------------------------- テレポート

    private static function sendTeleportAdminForm(RepositoryPool $pool, StoreHouse $store, Player $p, string $xuid): void
    {
        /** @var AccountStore $accountStore */
        $accountStore = $store->get(AccountStore::class);
        $name = $accountStore->getUserName($xuid);
        if ($name === "") $name = $xuid;

        $p->sendForm((new SimpleForm())
            ->setTitle("Admin -> Teleport")
            ->setText("§l{$name}§r さんとのテレポート")
            ->addElements(
                new ClosureButton("自分が{$name}さんの場所へ行く", null, function (Player $p) use ($pool, $store, $xuid, $name): void {
                    $target = AccountService::getPlayerByXuid($xuid);
                    if (!$target instanceof Player) {
                        $p->sendMessage("§c{$name} さんはオンラインではありません");
                        return;
                    }
                    $p->teleport($target->getPosition());
                    $p->sendMessage("§a{$name} さんの場所へテレポートしました");
                }),
                new ClosureButton("{$name}さんを自分の場所へ呼ぶ", null, function (Player $p) use ($pool, $store, $xuid, $name): void {
                    $target = AccountService::getPlayerByXuid($xuid);
                    if (!$target instanceof Player) {
                        $p->sendMessage("§c{$name} さんはオンラインではありません");
                        return;
                    }
                    $target->teleport($p->getPosition());
                    $target->sendMessage("§a" . $p->getName() . "さんの場所へテレポートされました");
                    $p->sendMessage("{$name} さんを自分の場所へ呼びました");
                }),
                new ClosureButton("戻る", null, function (Player $p) use ($pool, $store, $xuid): void {
                    self::sendUserAdminForm($pool, $store, $p, $xuid);
                }),
            ));
    }

    // ---------------------------------------------------------------- その他の操作

    private static function sendGamemodeForm(RepositoryPool $pool, StoreHouse $store, Player $p, string $xuid): void
    {
        $target = AccountService::getPlayerByXuid($xuid);
        if (!$target instanceof Player) {
            $p->sendMessage("§c対象はオフラインです");
            return;
        }
        $modes = ["サバイバル", "クリエイティブ", "アドベンチャー", "スペクテイター"];
        $slider = new StepSlider("ゲームモード", $modes);
        $p->sendForm((new ClosureCustomForm(function (Player $p) use ($pool, $store, $xuid, $slider, $modes): void {
            $target = AccountService::getPlayerByXuid($xuid);
            if (!$target instanceof Player) {
                $p->sendMessage("§c対象はオフラインです");
                return;
            }
            $mode = match ($slider->getValue()) {
                0 => GameMode::SURVIVAL(),
                1 => GameMode::CREATIVE(),
                2 => GameMode::ADVENTURE(),
                default => GameMode::SPECTATOR(),
            };
            $target->setGamemode($mode);
            $target->sendMessage("ゲームモードが" . $p->getName() . "さんによって" . $modes[$slider->getValue()] . "に変更されました");
            $p->sendMessage($target->getName() . "さんのゲームモードを" . $modes[$slider->getValue()] . "に変更しました");
            self::sendUserAdminForm($pool, $store, $p, $xuid);
        }))
            ->setTitle("Admin -> Gamemode")
            ->addElements(new Label($target->getName() . "さんのゲームモード"), $slider));
    }

    private static function sendMessageAdminForm(RepositoryPool $pool, StoreHouse $store, Player $p, string $xuid): void
    {
        $input = new Input("送るメッセージ", "メッセージ");
        $p->sendForm((new ClosureCustomForm(function (Player $p) use ($pool, $store, $xuid, $input): void {
            $message = trim($input->getValue());
            if ($message === "") {
                $p->sendMessage("§cメッセージを入力してください");
                return;
            }
            $target = AccountService::getPlayerByXuid($xuid);
            if (!$target instanceof Player) {
                $p->sendMessage("§c対象はオフラインです");
                return;
            }
            $target->sendMessage("§e[Admin] {$p->getName()}§r: {$message}");
            $p->sendMessage("{$target->getName()} さんに送信しました");
            self::sendUserAdminForm($pool, $store, $p, $xuid);
        }))
            ->setTitle("Admin -> Message")
            ->addElements(new Label("プレイヤーにメッセージを送ります"), $input));
    }

    private static function sendKickAdminForm(RepositoryPool $pool, StoreHouse $store, Player $p, string $xuid): void
    {
        $reasonInput = new Input("キックの理由", "理由（空でもOK）", "");
        $p->sendForm((new ClosureCustomForm(function (Player $p) use ($pool, $store, $xuid, $reasonInput): void {
            $reason = trim($reasonInput->getValue());
            $target = AccountService::getPlayerByXuid($xuid);
            if (!$target instanceof Player) {
                $p->sendMessage("§c対象はオフラインです");
                return;
            }
            $name = $target->getName();
            $p->sendForm((new ModalForm(
                new ClosureButton("キックする", null, function (Player $p) use ($pool, $store, $xuid, $name, $reason): void {
                    $target = AccountService::getPlayerByXuid($xuid);
                    if (!$target instanceof Player) {
                        $p->sendMessage("§c対象はオフラインです");
                        return;
                    }
                    $target->kick($reason === "" ? "管理者によってキックされました" : $reason);
                    $p->sendMessage("{$name} さんをキックしました");
                    self::sendForm($pool, $store, $p);
                }),
                new ClosureButton("やめる", null, function (Player $p) use ($pool, $store, $xuid): void {
                    self::sendUserAdminForm($pool, $store, $p, $xuid);
                })
            ))
                ->setTitle("Admin -> Kick")
                ->setText("{$name} さんをキックしますか？\n理由: " . ($reason === "" ? "（なし）" : $reason))
            );
        }))
            ->setTitle("Admin -> Kick")
            ->addElements(new Label("キックする理由を入力してください"), $reasonInput));
    }

    private static function sendBroadcastForm(RepositoryPool $pool, StoreHouse $store, Player $p): void
    {
        $input = new Input("全員に送るメッセージ", "お知らせ");
        $p->sendForm((new ClosureCustomForm(function (Player $p) use ($pool, $store, $input): void {
            $message = trim($input->getValue());
            if ($message === "") {
                $p->sendMessage("§cメッセージを入力してください");
                return;
            }
            $p->sendForm((new ModalForm(
                new ClosureButton("送信する", null, function (Player $p) use ($pool, $store, $message): void {
                    Server::getInstance()->broadcastMessage("§e[お知らせ]§r {$message}");
                    $p->sendMessage("全員にアナウンスしました");
                    self::sendForm($pool, $store, $p);
                }),
                new ClosureButton("やめる", null, function (Player $p) use ($pool, $store): void {
                    self::sendForm($pool, $store, $p);
                })
            ))
                ->setTitle("Admin -> Broadcast")
                ->setText("全員に送信しますか？\n\n{$message}")
            );
        }))
            ->setTitle("Admin -> Broadcast")
            ->addElements(new Label("オンラインの全員にメッセージを送ります"), $input));
    }

    private static function sendServerInfoForm(RepositoryPool $pool, StoreHouse $store, Player $p): void
    {
        $server = Server::getInstance();
        $online = $server->getOnlinePlayers();

        $worlds = [];
        foreach ($server->getWorldManager()->getWorlds() as $world) {
            $worlds[] = $world->getFolderName() . " (" . count($world->getPlayers()) . "人)";
        }

        $text = "§lサーバー情報§r\n"
            . "サーバーID: §7" . CoralReefPlugin::$serverID . "§r\n"
            . "オンライン: §a" . count($online) . "§r / " . $server->getMaxPlayers() . "人\n"
            . "TPS: §a" . number_format($server->getTicksPerSecond(), 2) . "§r\n"
            . "プラグイン: " . count($server->getPluginManager()->getPlugins()) . "個\n"
            . "ワールド: " . implode(", ", $worlds);

        $p->sendForm((new SimpleForm())
            ->setTitle("Admin -> Server Info")
            ->setText($text)
            ->addElement(new ClosureButton("更新", null, function (Player $p) use ($pool, $store): void {
                self::sendServerInfoForm($pool, $store, $p);
            }))
            ->addElement(new ClosureButton("戻る", null, function (Player $p) use ($pool, $store): void {
                self::sendForm($pool, $store, $p);
            })));
    }

    private static function sendOpListForm(RepositoryPool $pool, StoreHouse $store, Player $p): void
    {
        $ops = Server::getInstance()->getOps()->getAll();
        $form = (new SimpleForm())
            ->setTitle("Admin -> OP List")
            ->setText("OP権限を持つプレイヤー (" . count($ops) . "人)");
        foreach ($ops as $name => $value) {
            $name = (string)$name;
            $form->addElement(new ClosureButton($name, null, function (Player $p) use ($pool, $store, $name): void {
                if (!self::sendUserFormByName($pool, $store, $p, $name)) {
                    $p->sendMessage("§c{$name} さんのデータが見つかりませんでした");
                }
            }));
        }
        $form->addElement(new ClosureButton("戻る", null, function (Player $p) use ($pool, $store): void {
            self::sendForm($pool, $store, $p);
        }));
        $p->sendForm($form);
    }

    private static function getUser(StoreHouse $store, string $xuid): ?UserAccount
    {
        /** @var AccountStore $accountStore */
        $accountStore = $store->get(AccountStore::class);
        return $accountStore->getUser($xuid);
    }
}
