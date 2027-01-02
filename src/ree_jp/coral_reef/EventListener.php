<?php /** @noinspection PhpUnused */

/*
 *  CCCCC                        lll RRRRRR                 fff
 * CC    C  oooo  rr rr    aa aa lll RR   RR   eee    eee  ff
 * CC      oo  oo rrr  r  aa aaa lll RRRRRR  ee   e ee   e ffff
 * CC    C oo  oo rr     aa  aaa lll RR  RR  eeeee  eeeee  ff
 *  CCCCC   oooo  rr      aaa aa lll RR   RR  eeeee  eeeee ff
 *
 * Copyright (c) 2021-2021. Ree-jp(https://ree-jp.net)
 */

namespace ree_jp\coral_reef;


use Exception;
use pocketmine\block\BaseSign;
use pocketmine\block\Flowable;
use pocketmine\block\Liquid;
use pocketmine\block\VanillaBlocks;
use pocketmine\event\block\BlockBreakEvent;
use pocketmine\event\block\BlockBurnEvent;
use pocketmine\event\block\BlockPlaceEvent;
use pocketmine\event\block\BlockSpreadEvent;
use pocketmine\event\block\BlockUpdateEvent;
use pocketmine\event\entity\EntityDamageByEntityEvent;
use pocketmine\event\entity\EntityDamageEvent;
use pocketmine\event\entity\EntityTeleportEvent;
use pocketmine\event\inventory\InventoryCloseEvent;
use pocketmine\event\inventory\InventoryTransactionEvent;
use pocketmine\event\Listener;
use pocketmine\event\player\PlayerBucketEmptyEvent;
use pocketmine\event\player\PlayerBucketEvent;
use pocketmine\event\player\PlayerBucketFillEvent;
use pocketmine\event\player\PlayerDropItemEvent;
use pocketmine\event\player\PlayerGameModeChangeEvent;
use pocketmine\event\player\PlayerInteractEvent;
use pocketmine\event\player\PlayerItemConsumeEvent;
use pocketmine\event\player\PlayerItemUseEvent;
use pocketmine\event\server\DataPacketReceiveEvent;
use pocketmine\network\mcpe\protocol\BlockActorDataPacket;
use pocketmine\network\mcpe\protocol\types\CacheableNbt;
use pocketmine\inventory\ArmorInventory;
use pocketmine\item\VanillaItems;
use pocketmine\item\WritableBookBase;
use pocketmine\nbt\tag\CompoundTag;
use pocketmine\player\Player;
use pocketmine\scheduler\ClosureTask;
use pocketmine\Server;
use pocketmine\utils\TextFormat;
use ree_jp\coral_reef\account\AccountService;
use ree_jp\coral_reef\account\AccountStore;
use ree_jp\coral_reef\account\SettingManager;
use ree_jp\coral_reef\form\account\PlayerInfoForm;
use ree_jp\coral_reef\form\item\HerbicideForm;
use ree_jp\coral_reef\form\land\LandForm;
use ree_jp\coral_reef\gatya\items\ReefItems;
use ree_jp\coral_reef\gatya\items\SpecialItemService;
use ree_jp\coral_reef\form\item\DocsForm;
use ree_jp\coral_reef\item\CustomItemService;
use ree_jp\coral_reef\land\LandService;
use ree_jp\coral_reef\land\LandStore;
use ree_jp\coral_reef\session\SessionStore;
use ree_jp\coral_reef\shop\ShopService;
use ree_jp\coral_reef\shop\ShopStore;
use ree_jp\coral_reef\sql\mysql\SQLRepository;
use ree_jp\coral_reef\sql\RepositoryPool;
use ree_jp\coral_reef\sql\SettingConst;
use ree_jp\coral_reef\task\EffectTask;
use ree_jp\stackstorage\api\StackStorageAPI;
use Throwable;

class EventListener implements Listener
{
    public function __construct(private RepositoryPool $pool, private StoreHouse $store, private AccountStore $accountStore, private LandStore $landStore,
                                private ShopStore      $shopStore, private SessionStore $sessionStore)
    {
    }


    public function onDamage(EntityDamageEvent $ev): void
    {
        $p = $ev->getEntity();
        if (!$p instanceof Player) return;
        if ($this->accountStore->hasValue($p->getXuid(), 'wait_action')) {
            $ev->cancel();
            return;
        }

        $health = $p->getHealth();
        if ($ev instanceof EntityDamageByEntityEvent) {
            $enemy = $ev->getDamager();
            if ($enemy instanceof Player && $enemy->isSneaking()) {
                PlayerInfoForm::sendForm($enemy, $p, $this->store, $this->pool);
            }
            $ev->cancel();
            return;
        }
        switch ($ev->getCause()) {
            case EntityDamageEvent::CAUSE_FALL:
                $ev->setBaseDamage(0);
                break;

            case EntityDamageEvent::CAUSE_VOID:
                $health = -1;
                break;

            default:
                $ev->cancel();
        }
        if ($health <= $ev->getFinalDamage()) {
            $ev->cancel();
            $p->setHealth($p->getMaxHealth());
            $p->getHungerManager()->setFood($p->getHungerManager()->getMaxFood());
            $p->teleport(Server::getInstance()->getWorldManager()->getDefaultWorld()->getSpawnLocation());
            Server::getInstance()->broadcastMessage(TextFormat::DARK_GRAY . '[Death] ' . $p->getDisplayName());
            $p->sendActionBarMessage(TextFormat::GRAY . '死亡したため、スポーン地点に転送されました');
        }
    }

    /**
     * @priority LOW
     */
    public function onBreakLow(BlockBreakEvent $ev): void
    {
        $p = $ev->getPlayer();
        if ($this->accountStore->hasValue($p->getXuid(), 'wait_action')) {
            $ev->cancel();
            return;
        }
        if (LandService::protect($this->landStore, $this->accountStore, $p, $ev->getBlock()->getPosition(),
            "このワールドでブロックを掘ることはできません", false, !$ev->getBlock() instanceof Flowable)) {
            $ev->cancel();
            return;
        }
        if ($this->accountStore->hasValue($p->getXuid(), 'skill_cool_time') &&
            !SettingManager::isEnableOption($p->getXuid(), SettingConst::ALLOW_COOL_TIME_DIG)) {
            $p->sendPopup(TextFormat::GRAY . "クールタイム中にブロックを掘ることはできません!!");
            $ev->cancel();
        }
    }

    /**
     * @priority MONITOR
     */
    public function onBreakMonitor(BlockBreakEvent $ev): void
    {
        $p = $ev->getPlayer();
        if ($ev->isCancelled()) return;
        if ($this->accountStore->hasValue($p->getXuid(), "herbicide_break")) return;

        if ($p->isCreative() && !is_null($this->shopStore->findShop($ev->getBlock()->getPosition()))) {
            $this->shopStore->removeShop($ev->getBlock()->getPosition());
            $p->sendMessage(TextFormat::GREEN . "ショップを破壊しました");
        }

        /** @var SQLRepository $sqlRepo */
        $sqlRepo = $this->pool->get(SQLRepository::class);

        try {
            AccountService::blockBroken($sqlRepo, $this->landStore, $this->accountStore, $p, $ev->getBlock(), $this->sessionStore->getSessionData($p->getXuid()));
        } catch (Exception $e) {
            $p->sendMessage(TextFormat::RED . 'エラーが発生しました');
            Server::getInstance()->getLogger()->error('[blockBroke]' . $p->getName() . 'の処理中に' . $e->getMessage());
        }
        try {
            $drops = [];
            foreach ($ev->getDrops() as $dropItem) {
                if ($dropItem->getTypeId() === VanillaBlocks::SHULKER_BOX()->getTypeId() || $dropItem->getTypeId() === VanillaBlocks::DYED_SHULKER_BOX()->getTypeId()) {
                    $p->sendMessage("シェルカーボックスを一括破壊することは出来ません");
                    $drops[] = $dropItem;
                } else StackStorageAPI::$instance->add($p->getXuid(), $dropItem);
            }
            $ev->setDrops($drops);
        } catch (Throwable) { // StackStorageAPIが見つからなかった場合
            $p->sendMessage(TextFormat::RED . 'ストレージにアクセスできませんでした');
        }
    }

    /**
     * @priority LOW
     */
    public function onPlace(BlockPlaceEvent $ev): void
    {
        $p = $ev->getPlayer();
        if ($this->accountStore->hasValue($p, 'wait_action')) {
            $ev->cancel();
            return;
        }

        // 5.x BlockTransaction::getBlocks() yields [$x, $y, $z, $block] tuples, not Block objects.
        foreach ($ev->getTransaction()->getBlocks() as [, , , $block]) {
            if (LandService::protect($this->landStore, $this->accountStore, $p, $block->getPosition(),
                "このワールドでブロックを設置することはできません", false, true)) {
                $ev->cancel();
            }
        }
    }

    /**
     * @priority MONITOR
     */
    public function onPlaceMonitor(BlockPlaceEvent $ev): void
    {
        $this->sessionStore->getSessionData($ev->getPlayer()->getXuid())->placeBlock();
    }

    public function onSpread(BlockSpreadEvent $ev): void
    {
        if ($ev->getSource() instanceof Liquid || in_array($ev->getSource()->getPosition()->getWorld()->getFolderName(), LandService::LOBBY_WORLD)) {
            $ev->cancel();
        }
    }

    public function onBucketFill(PlayerBucketFillEvent $ev): void
    {
        $this->onBucket($ev);
    }

    public function onBucketEmpty(PlayerBucketEmptyEvent $ev): void
    {
        $this->onBucket($ev);
    }

    private function onBucket(PlayerBucketEvent $ev): void
    {
        $p = $ev->getPlayer();
        if ($this->accountStore->hasValue($p, "wait_action")) {
            $ev->cancel();
            return;
        }

        if (LandService::protect($this->landStore, $this->accountStore, $p, $ev->getBlockClicked()->getPosition(),
            "このワールドでバケツを使用することはできません", false, true)) {
            $ev->cancel();
        }
    }

    public function onUpdate(BlockUpdateEvent $ev): void
    {
        $blId = $ev->getBlock()->getTypeId();
        if (
//            ($blId === BlockLegacyIds::FLOWING_WATER) ||
        ($blId === VanillaBlocks::WATER()->getTypeId())) {
            $ev->cancel();
        }
    }

    public function onUse(PlayerItemUseEvent $ev): void
    {
        $p = $ev->getPlayer();
        $xuid = $p->getXuid();
        if ($this->accountStore->hasValue($xuid, 'wait_action')) {
            $ev->cancel();
            return;
        }

        switch ($ev->getItem()->getTypeId()) {
            case VanillaItems::LAVA_BUCKET()->getTypeId():
            case VanillaItems::FLINT_AND_STEEL()->getTypeId():
                $ev->cancel();
                $p->kick(TextFormat::DARK_RED . "このアイテムは使用出来ません");
                break;

            case VanillaItems::STICK()->getTypeId():
                Server::getInstance()->dispatchCommand($p, "menu");
                break;

            case VanillaItems::DYE()->getTypeId():
                $nbt = $ev->getItem()->getNamedTag();
                if ($nbt->getCompoundTag("herbicide_scale") instanceof CompoundTag) {
                    if ($this->accountStore->hasValue($xuid, 'form_cool_time')) break;
                    $this->accountStore->setValue($xuid, 'form_cool_time', 10);
                    HerbicideForm::sendForm($this->accountStore, $p);
                }
                break;

            case VanillaItems::BOOK()->getTypeId():
                $nbt = $ev->getItem()->getNamedTag();
                if ($nbt->getByte(CustomItemService::DOCS_BOOK_TAG, 0) === 1) {
                    if ($this->accountStore->hasValue($xuid, 'form_cool_time')) break;
                    $this->accountStore->setValue($xuid, 'form_cool_time', 10);
                    DocsForm::sendForm($p);
                }
                break;
        }
    }

    public function onTouch(PlayerInteractEvent $ev): void
    {
        $p = $ev->getPlayer();
        $item = $ev->getItem();
        $xuid = $p->getXuid();
        /** @var SQLRepository $sqlRepo */
        $sqlRepo = $this->pool->get(SQLRepository::class);
        if ($this->accountStore->hasValue($xuid, 'wait_action')) {
            $ev->cancel();
            return;
        }

        switch ($item->getTypeId()) {
            case VanillaItems::LAVA_BUCKET()->getTypeId():
            case VanillaItems::FLINT_AND_STEEL()->getTypeId():
                $ev->cancel();
                $p->kick(TextFormat::DARK_RED . "このアイテムは使用出来ません");
                break;

            case VanillaItems::COMPASS()->getTypeId():
                if ($this->accountStore->hasValue($xuid, "form_cool_time")) break;
                $this->accountStore->setValue($xuid, "form_cool_time", 10);
                $pos = $ev->getBlock()->getPosition();
                Server::getInstance()->dispatchCommand($p, "block-log {$pos->getFloorX()} {$pos->getFloorY()} {$pos->getFloorZ()}");
                break;

            case VanillaItems::CLOCK()->getTypeId():
                if ($p->isSneaking()) {
                    if ($this->accountStore->hasValue($xuid, 'particle_cool_time')) break;
                    $this->accountStore->setValue($xuid, 'particle_cool_time', 20);
                    LandService::checkSpace($this->landStore, $p);
                } else {
                    if ($this->accountStore->hasValue($xuid, 'form_cool_time')) break;
                    $this->accountStore->setValue($xuid, 'form_cool_time', 10);
                    LandForm::sendLandCreateAssistForm($this->pool, $this->store, $p, $ev->getBlock()->getPosition());
                }
                break;

            case VanillaItems::STICK()->getTypeId():
                Server::getInstance()->dispatchCommand($p, "menu");
                break;

            case VanillaItems::DYE()->getTypeId():
                $nbt = $item->getNamedTag();
                if ($nbt->getCompoundTag("herbicide_scale") instanceof CompoundTag) {
                    if ($this->accountStore->hasValue($xuid, 'form_cool_time')) break;
                    $this->accountStore->setValue($xuid, 'form_cool_time', 10);
                    HerbicideForm::sendForm($this->accountStore, $p);
                }
                break;
        }

        if ($ev->getBlock() instanceof BaseSign) {
            if (!$this->accountStore->hasValue($xuid, 'form_cool_time')) {
                $this->accountStore->setValue($xuid, 'form_cool_time', 10);
                ShopService::showShop($sqlRepo, $p, $this->shopStore, $ev->getBlock()->getPosition());
            }
        }
        // 書見台は「本を開いて読む」操作を保護しない（誰でも閲覧できる）。
        // 本を置く・入れ替える（本を手に持って右クリック）と、本を取り出す（左クリック）だけ保護する。
        if ($ev->getBlock()->getTypeId() === VanillaBlocks::LECTERN()->getTypeId()) {
            if ($ev->getAction() === PlayerInteractEvent::LEFT_CLICK_BLOCK || $item instanceof WritableBookBase) {
                if (LandService::protect($this->landStore, $this->accountStore, $p, $ev->getBlock()->getPosition(),
                    "この書見台から本を出し入れすることはできません")) {
                    $ev->cancel();
                }
            }
            return;
        }

        if (in_array($ev->getBlock()->getTypeId(),
            [VanillaBlocks::GRASS()->getTypeId(), VanillaBlocks::DIRT()->getTypeId(), VanillaBlocks::ITEM_FRAME()->getTypeId(), VanillaBlocks::CHEST()->getTypeId()])) {
            if (LandService::protect($this->landStore, $this->accountStore, $p, $ev->getBlock()->getPosition(),
                "このワールドでこのブロックに変更を加えることはできません")) {
                $ev->cancel();
                return;
            }
        }

        if (LandService::protect($this->landStore, $this->accountStore, $p, $ev->getBlock()->getPosition(), null, true)) {
            $ev->cancel();
        }
    }


    /**
     * 看板の文字書き換えを土地保護で止める。
     * クライアントは右クリックで編集UIを開けてしまい、確定時に BlockActorData が飛んでくるので、
     * 保護下ではパケットを落として元の文字を送り直す（＝勝手に書き換わらない）。
     * @priority LOWEST
     */
    public function onSignEdit(DataPacketReceiveEvent $ev): void
    {
        $packet = $ev->getPacket();
        if (!($packet instanceof BlockActorDataPacket)) return;
        $player = $ev->getOrigin()->getPlayer();
        if ($player === null) return;

        $pos = $packet->blockPosition;
        $world = $player->getWorld();
        if ($pos->getY() < -64 || $pos->getY() > 320) return;
        $block = $world->getBlockAt($pos->getX(), $pos->getY(), $pos->getZ());
        if (!($block instanceof BaseSign)) return;

        // ロビー系ワールドは建築と同じルール（OP かつ クリエイティブのみ可）、それ以外は土地保護で判定
        if (in_array($world->getFolderName(), LandService::LOBBY_WORLD, true)) {
            $blocked = !(AccountService::isOp($player) && $player->isCreative());
        } else {
            $blocked = LandService::protect($this->landStore, $this->accountStore, $player, $block->getPosition(), null, true);
        }

        if ($blocked) {
            $ev->cancel();
            $tile = $world->getTileAt($pos->getX(), $pos->getY(), $pos->getZ());
            if ($tile !== null) {
                $player->getNetworkSession()->sendDataPacket(BlockActorDataPacket::create($pos, new CacheableNbt($tile->saveNbt())));
            }
            $player->sendPopup(in_array($world->getFolderName(), LandService::LOBBY_WORLD, true) ? "§cロビーでは看板を編集できません" : "§cこの土地は保護されているため看板を編集できません");
        }
    }

    public function onDrop(PlayerDropItemEvent $ev): void
    {
        $p = $ev->getPlayer();
        if ($p->getInventory()->getItemInHand()->equals($ev->getItem())) {
            if (!$this->accountStore->hasValue($p->getXuid(), "allow_drop")) {
                $this->accountStore->setValue($p->getXuid(), "allow_drop", 20 * 10);
                $p->sendPopup("10秒以内にもう一度アイテムを落とそうとすると落とすことができます");
                $ev->cancel();
            }
        }
    }

    public function onTeleport(EntityTeleportEvent $ev): void
    {
        $p = $ev->getEntity();
        if (!$p instanceof Player) return;
        if ($this->accountStore->hasValue($p->getXuid(), 'wait_action')) {
            $ev->cancel();
            return;
        }
        $fromLevelName = $ev->getFrom()->getWorld()->getFolderName();
        $toLevelName = $ev->getTo()->getWorld()->getFolderName();
        $isWorldChange = $fromLevelName !== $toLevelName;

        if ($isWorldChange) {
            AccountService::updateFly($p, $ev->getTo()->world->getFolderName());
            unset($this->landStore->pos[$p->getXuid()]);

            if (SettingManager::isEnableOption($p->getXuid(), SettingConst::SHOP_2CHUNK)) {
                if ($toLevelName == "shop") {
                    $p->sendMessage("ショップ負荷軽減(テスト機能)が§a有効§rになっています");
                    $p->setViewDistance(2);
                } else if ($p->getViewDistance() == 2) {
                    CoralReefPlugin::$plugin->getScheduler()->scheduleDelayedTask(new ClosureTask(function () use ($p): void {
                        if (!$p->isOnline()) return;
                        $p->setViewDistance(Server::getInstance()->getViewDistance());
                    }), 10);
                }
            }
        }
    }

    public function onClose(InventoryCloseEvent $ev): void
    {
        $p = $ev->getPlayer();
        if ($this->accountStore->hasValue($p->getXuid(), "item_renew_cool_time")) return;
        $this->accountStore->setValue($p->getXuid(), "item_renew_cool_time", 20 * 60);

        foreach ($p->getInventory()->getContents() as $slot => $item) {
            $nbt = $item->getNamedTag();
            $xuid = $nbt->getString("owner", $p->getXuid());

            $renewItem = SpecialItemService::getRenewItem($xuid, $nbt->getString(ReefItems::REEF_SP_ITEM, "unknown"), (method_exists($item, 'getMeta') ? $item->getMeta() : 0), $item->getCount(),
                $this->accountStore);
            if (!is_null($renewItem) && !$item->equals($renewItem)) {
                $p->getInventory()->setItem($slot, $renewItem->setCount($item->getCount()));
            }
        }
    }

    /**
     * @priority MONITOR
     */
    public function onEat(PlayerItemConsumeEvent $ev): void
    {
        $p = $ev->getPlayer();
        $food = $ev->getItem();
        $nbt = $food->getNamedTag();
        $tag = $nbt->getByte("reef_infinite_food", 99999);
        if (($tag !== 99999) && $p->getHungerManager()->isHungry()) {
            CoralReefPlugin::$plugin->getScheduler()->scheduleDelayedTask(new ClosureTask(function () use ($food, $p): void {
                $p->getInventory()->addItem($food->setCount(1));
            }), 3);
        }
    }

    /**
     * @priority LOWEST
     */
    public function onBurn(BlockBurnEvent $ev): void
    {
        $ev->cancel();
    }

    /**
     * @priority LOWEST
     */
    public function onTransactionLowest(InventoryTransactionEvent $ev): void
    {
        if ($this->accountStore->hasValue($ev->getTransaction()->getSource()->getXuid(), "wait_action")) {
            $ev->cancel();
        }
    }

    /**
     * @priority MONITOR
     */
    public function onTransactionMonitor(InventoryTransactionEvent $ev): void
    {
        $transaction = $ev->getTransaction();
        foreach ($transaction->getInventories() as $inv) {
            if ($inv instanceof ArmorInventory) { // 防具を動かしたとき、エフェクトの更新をする
                CoralReefPlugin::$plugin->getScheduler()->scheduleDelayedTask(new ClosureTask(function () use ($transaction): void {
                    EffectTask::updateEffect($transaction->getSource());
                }), 3);
                return;
            }
        }
    }

    /**
     * @priority MONITOR
     */
    public function onModeChangeMonitor(PlayerGameModeChangeEvent $ev): void
    {
        CoralReefPlugin::$plugin->getScheduler()->scheduleDelayedTask(new ClosureTask(function () use ($ev): void {
            if ($ev->getPlayer()->isOnline()) {
                AccountService::updateFly($ev->getPlayer(), $ev->getPlayer()->getWorld()->getFolderName());
            }
        }), 3);
    }
}
