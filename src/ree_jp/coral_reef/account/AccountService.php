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

namespace ree_jp\coral_reef\account;


use Exception;
use pocketmine\block\Block;
use pocketmine\math\Vector3;
use pocketmine\network\mcpe\protocol\types\DeviceOS;
use pocketmine\player\Player;
use pocketmine\scheduler\ClosureTask;
use pocketmine\Server;
use pocketmine\world\Position;
use ree_jp\coral_reef\libs\poggit\libasynql\SqlError;
use ree_jp\coral_reef\CoralReefPlugin;
use ree_jp\coral_reef\land\LandStore;
use ree_jp\coral_reef\money\MoneyCache;
use ree_jp\coral_reef\money\MoneyService;
use ree_jp\coral_reef\quest\QuestManager;
use ree_jp\coral_reef\session\SessionData;
use ree_jp\coral_reef\skill\BreakSkill;
use ree_jp\coral_reef\skill\SkillManager;
use ree_jp\coral_reef\skill\TreeBreakService;
use ree_jp\coral_reef\sql\mysql\SQLRepository;
use ree_jp\coral_reef\sql\RepositoryPool;
use ree_jp\coral_reef\sql\SettingConst;
use ree_jp\coral_reef\sql\SQLConst;
use ree_jp\coral_reef\StoreHouse;
use ree_jp\coral_reef\task\ServerUpdateTask;
use ree_jp\coral_reef\libs\SOFe\AwaitGenerator\Await;

class AccountService
{
    const color = [1, 2, 3, 4, 5, 6, 7, 8, 9, "a", "b", "c", "d", "e", "f", "g", "l", "o"];

    const STOP_FLY_WORLD = array("lobby", "shop");

    static function userJoin(SQLRepository $repo, AccountStore $store, Player $p): void
    {
        $xuid = $p->getXuid();
        $store->setValue($xuid, "skill_cool_time", 0);

        QuestManager::updateQuests($repo, $store, $xuid);
        GiftService::checkAllExpired($repo, $xuid);
        SettingManager::updateShowCoordinates($repo, $p);
        SettingManager::updateOption($repo, $p, SettingConst::SNEAK_SKILL);
        SettingManager::updateOption($repo, $p, SettingConst::HIDE_SERVER_TIP);
        SettingManager::updateOption($repo, $p, SettingConst::NO_FREEZE_WATER);
        SettingManager::updateOption($repo, $p, SettingConst::BREAK_UNDER_GROUND);
        SettingManager::updateOption($repo, $p, SettingConst::ALLOW_COOL_TIME_DIG);
        SettingManager::updateOption($repo, $p, SettingConst::OFF_COOL_TIME_SOUND);
        SettingManager::updateOption($repo, $p, SettingConst::DENNY_PLAYER_TELEPORT);
        SettingManager::updateOption($repo, $p, SettingConst::SHOP_2CHUNK);

        self::updateFly($p, $p->getWorld()->getFolderName());

        BossBarAPI::getInstance()->sendBossBar($p, "読み込み中...", $p->getId());

        CoralReefPlugin::$plugin->getScheduler()->scheduleDelayedTask(new ClosureTask(function () use ($repo, $p): void {
            if (!$p->isOnline()) return;
            if (!SettingManager::isEnableOption($p->getXuid(), SettingConst::SHOP_2CHUNK)) {
                if (isset($p->getPlayerInfo()->getExtraData()["DeviceOS"]) && $p->getPlayerInfo()->getExtraData()["DeviceOS"] == DeviceOS::NINTENDO) {
                    $p->sendMessage("端末をNintendo Switchと認識しました\n負荷軽減を自動的に有効します");
                    $repo->setValue($p->getXuid(), SQLConst::TYPE_SETTINGS, SettingConst::SHOP_2CHUNK, "true", function () use ($p, $repo): void {
                        SettingManager::updateOption($repo, $p, SettingConst::SHOP_2CHUNK);
                    },
                        function (SqlError $error) use ($p) {
                            $p->sendMessage('エラーが発生しました');
                            Server::getInstance()->getLogger()->critical("[SettingSave Switch Auto shop_2chunk]" . $error->getMessage());
                        });
                }
            }
        }), 20);
    }

    static function userQuit(RepositoryPool $pool, AccountStore $store, Player $p): void
    {
        $xuid = $p->getXuid();

        if ($store->hasValue($xuid, 'transfer_server')) {
            $store->setValue($xuid, 'transfer_server', 0);
        } else {
            $account = $store->getUser($xuid);
            if (!is_null($account) && $account->loaded) {
                Await::g2c($account->save($pool, $p));
            }
        }
        /** @var $sqlRepo SQLRepository */
        $sqlRepo = $pool->get(SQLRepository::class);
        MoneyCache::purge($sqlRepo, $xuid);

        // フライを無効にする
        self::updateFly($p, $p->getWorld()->getFolderName(), false);
        BossBarAPI::getInstance()->deleteData($p);
    }

    /**
     * @param SQLRepository $repo
     * @param LandStore $landStore
     * @param AccountStore $store
     * @param Player $p
     * @param Block $bl
     * @param SessionData $session
     * @return void
     * @throws Exception
     */
    static function blockBroken(SQLRepository $repo, LandStore $landStore, AccountStore $store, Player $p, Block $bl, SessionData $session): void
    {
        $xuid = $p->getXuid();
        $user = $store->getUser($xuid);
        $skill = $user->skill;
        $user->addXp($p, ServerUpdateTask::$exp_buff);

        $session->breakBlock();
        if ($store->hasValue($xuid, "tree_cut")) {
            MoneyService::addMoney($repo, $xuid, 1);
        } else {
            $session->runSkill();
            MoneyService::addMoney($repo, $xuid, 10);

            if ($skill instanceof BreakSkill && $p->isSurvival()) {
                if (!$store->hasValue($xuid, 'skill_cool_time') && !($p->isSneaking() &&
                        !SettingManager::isEnableOption($xuid, SettingConst::SNEAK_SKILL))) {
                    if (((($p->getPosition()->getX() - 1) === $bl->getPosition()->getX()) || (($p->getPosition()->getX() + 1) === $bl->getPosition()->getX())) &&
                        ((($p->getPosition()->getZ() - 1) === $bl->getPosition()->getZ()) || (($p->getPosition()->getZ() + 1) === $bl->getPosition()->getZ()))
                        && ($p->getPosition()->getY() - 1 === $bl->getPosition()->getY()) &&
                        SettingManager::isEnableOption($xuid, SettingConst::BREAK_UNDER_GROUND)) {
                        $p->sendPopup("地面にスキルをは発動できません\n設定で変更できます");
                        return;
                    }

                    $handItem = $p->getInventory()->getItemInHand();
                    $handItemTag = $handItem->getNamedTag();
                    if (TreeBreakService::isTree($bl) && $handItemTag->getByte(TreeBreakService::TREE_CUT, 0) === 1) {
                        $store->setValue($xuid, "tree_cut");
                        TreeBreakService::runBreak($p, $handItem, $bl->getPosition());
                        $store->setValue($xuid, "tree_cut", 0);
                    }

                    SkillManager::skillActive($repo, $landStore, $store, $p, $session, $bl);
                }
            }
        }
    }

    static function getPlayerByXuid(string $xuid): ?Player
    {
        foreach (Server::getInstance()->getOnlinePlayers() as $p) {
            if ($p->getXuid() === $xuid) return $p;
        }
        return null;
    }

    static function isOp(Player $p): bool
    {
        return Server::getInstance()->isOp($p->getName());
    }

    static function teleport(Player $p, string $levelName, Vector3 $pos = null): void
    {
        $world = Server::getInstance()->getWorldManager()->getWorldByName($levelName);
        if (is_null($world)) {
            $p->sendMessage('ワールドが見つかりませんでした');
        } else {
            if (is_null($pos)) {
                try{
                    $pos = $world->getSafeSpawn();
                }catch(\pocketmine\world\WorldException){
                    $p->sendMessage('このワールドはまだ準備できていません（地形未生成）');
                    return;
                }
            } else {
                $pos = Position::fromObject($pos, $world);
            }
            $p->teleport($pos);
        }
    }

    static function updateFly(Player $p, string $world, ?bool $allow = null): void
    {
        if ($p->isCreative()) {
            return;
        }
        if (is_null($allow)) {
            $allow = !in_array($world, AccountService::STOP_FLY_WORLD);
        }
        if ($allow && $p->isSurvival()) {
            $p->setAllowFlight(true);
            $p->setFlying(true);
            $p->sendPopup("このワールドでは飛行できます");
        } else {
            $p->setFlying(false);
            $p->setAllowFlight(false);
            $p->sendPopup("このワールドでは飛行することはできません");
        }
    }

    static function updateBossBar(Player $p): void
    {
        /** @var $accountStore AccountStore */
        $accountStore = StoreHouse::$instance->get(AccountStore::class);
        $user = $accountStore->getUser($p->getXuid());
        if (is_null($user)) return;

        if (isset(Experiment::LEVEL_EXPERIMENT[$user->level])) {
            $oldLevelExp = Experiment::LEVEL_EXPERIMENT[$user->level];
            $percent = round(($user->experience - $oldLevelExp) / ($user->experience + $user->necessaryExperience - $oldLevelExp), 5);
            BossBarAPI::getInstance()->setTitle($p, "レベル:" . $user->level . "   レベルアップまで $user->necessaryExperience 経験値", $p->getId());
            BossBarAPI::getInstance()->setPercent($p, $percent, $p->getId());
        } else {
            BossBarAPI::getInstance()->setTitle($p, "レベル:" . $user->level . "    レベル上限", $p->getId());
            BossBarAPI::getInstance()->setPercent($p, 1, $p->getId());
        }
    }

    static function autoSaveWarpName(): string
    {
        return "[auto-save]" . CoralReefPlugin::$serverID;
    }

    static function colorFullText(string $text): string
    {
        $result = "";
        for ($i = 0; $i < strlen($text); $i++) {
            $result .= "§" . self::color[mt_rand(0, 17)] . $text[$i] . "§r";
        }
        return $result;
    }
}
