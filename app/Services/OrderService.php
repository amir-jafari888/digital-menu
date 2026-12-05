<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\Code;
use App\Core\Database;
use App\Core\Logger;
use App\Core\TenantContext;
use App\Core\Validator;
use App\Models\Customer;
use App\Models\Menu;
use App\Models\Order;
use App\Models\Product;
use Throwable;

/**
 * Order placement and lifecycle.
 *
 * Prices, names and availability ALWAYS come from the database. The client only
 * chooses product ids and quantities, so a tampered request cannot change the
 * amount charged. Everything runs in one transaction.
 */
final class OrderService
{
    private const MAX_LINES = 40;
    private const MAX_QTY_PER_LINE = 20;
    private const MAX_TOTAL_QTY = 60;

    /** Shared order lifecycle definition used by both the service and dashboard UI. */
    private const STATUS_TRANSITIONS = [
        'pending' => ['confirmed', 'canceled'],
        'confirmed' => ['preparing', 'canceled'],
        'preparing' => ['ready', 'canceled'],
        'ready' => ['completed', 'canceled'],
        'completed' => [],
        'canceled' => [],
    ];

    /** @return array<string,mixed> */
    public static function dashboardWorkflowDefinition(TenantContext $context): array
    {
        $authorization = new AuthorizationService();
        $authorization->require($context, 'orders.view');
        $canManage = $authorization->allows($context, 'orders.update');

        return [
            'industry' => 'restaurant',
            'subject_type' => 'order',
            'statuses' => Order::STATUSES,
            'transitions' => $canManage ? self::STATUS_TRANSITIONS : [],
            'status_labels' => Order::STATUS_LABELS,
        ];
    }

    /** @return array<string,mixed> */
    public static function dashboardDetail(TenantContext $context, int $orderId): array
    {
        (new AuthorizationService())->require($context, 'orders.view');
        if ($orderId < 1) {
            throw new \InvalidArgumentException('Invalid order identifier.');
        }

        $order = Database::one(
            'SELECT id,code,type,status,subtotal,total,placed_at,completed_at,table_id,customer_id,
                    (SELECT kt.id FROM hospitality_kitchen_tickets kt WHERE kt.tenant_id=orders.tenant_id AND kt.product_id=orders.saas_product_id AND kt.branch_id=orders.branch_id AND kt.order_id=orders.id LIMIT 1) AS kitchen_ticket_id,
                    (SELECT kt.status FROM hospitality_kitchen_tickets kt WHERE kt.tenant_id=orders.tenant_id AND kt.product_id=orders.saas_product_id AND kt.branch_id=orders.branch_id AND kt.order_id=orders.id LIMIT 1) AS kitchen_ticket_status
             FROM orders WHERE id=? AND tenant_id=? AND saas_product_id=? AND branch_id=?',
            [$orderId, $context->tenantId, $context->productId, $context->branchId]
        );
        if ($order === null) {
            throw new \DomainException('Order not found in the selected tenant and branch.');
        }

        return $order;
    }

    /**
     * @param array<string, mixed> $input  items[], type, note, customer_phone, customer_name
     * @return array{ok: bool, order?: array, error?: string}
     */
    public static function place(
        int $tenantId,
        array $input,
        ?int $menuId = null,
        ?int $tableId = null,
        ?int $actorUserId = null
    ): array {
        $rawItems = $input['items'] ?? [];
        if (!is_array($rawItems) || $rawItems === []) {
            return ['ok' => false, 'error' => 'سبد خرید خالی است.'];
        }
        if (count($rawItems) > self::MAX_LINES) {
            return ['ok' => false, 'error' => 'تعداد اقلام سفارش بیش از حد مجاز است.'];
        }

        $wanted = [];
        foreach ($rawItems as $line) {
            if (!is_array($line)) {
                return ['ok' => false, 'error' => 'یکی از اقلام سفارش نامعتبر است.'];
            }
            $id  = (int) ($line['id'] ?? $line['product_id'] ?? 0);
            $qty = (int) ($line['qty'] ?? $line['quantity'] ?? 0);
            if ($id <= 0 || $qty <= 0 || $qty > self::MAX_QTY_PER_LINE) {
                return ['ok' => false, 'error' => 'شناسه یا تعداد یکی از اقلام سفارش معتبر نیست.'];
            }
            $wanted[$id] = ($wanted[$id] ?? 0) + $qty;
            if ($wanted[$id] > self::MAX_QTY_PER_LINE) {
                return ['ok' => false, 'error' => 'تعداد یک قلم سفارش بیش از حد مجاز است.'];
            }
        }

        if ($wanted === []) {
            return ['ok' => false, 'error' => 'هیچ قلم معتبری در سبد خرید نیست.'];
        }
        if (array_sum($wanted) > self::MAX_TOTAL_QTY) {
            return ['ok' => false, 'error' => 'تعداد کل اقلام سفارش بیش از حد مجاز است.'];
        }

        if ($menuId === null) {
            return ['ok' => false, 'error' => 'ثبت سفارش به منوی متعلق به محصول نیاز دارد.'];
        }
        $menu = Database::one(
            'SELECT m.id,m.saas_product_id,m.is_published FROM menus m
             JOIN saas_products p ON p.id=m.saas_product_id
             JOIN tenants t ON t.id=m.tenant_id
             JOIN industries i ON i.id=p.industry_id
             WHERE m.id=? AND m.tenant_id=? AND (t.industry_id=p.industry_id OR i.slug=\'other\') AND p.status<>\'disabled\' AND i.status<>\'disabled\' LIMIT 1',
            [$menuId,$tenantId]
        );
        if ($menu === null || $menu['saas_product_id'] === null) {
            return ['ok' => false, 'error' => 'منو باید منتشر شده و به محصول SaaS همین کسب‌وکار متصل باشد.'];
        }
        $menuProductId=(int)$menu['saas_product_id'];
        $type = (string) ($input['type'] ?? 'dine_in');
        if (!in_array($type, ['dine_in', 'takeaway', 'delivery'], true)) {
            $type = 'dine_in';
        }

        $note  = Validator::cleanText((string) ($input['note'] ?? ''));
        $note  = mb_substr($note, 0, 500);
        $phone = trim((string) ($input['customer_phone'] ?? ''));
        $name  = Validator::cleanText((string) ($input['customer_name'] ?? ''));

        $branchId = 0;
        if ($tableId !== null) {
            $branchValue = Database::scalar(
                'SELECT branch_id FROM dining_tables WHERE id=? AND tenant_id=?',
                [$tableId, $tenantId]
            );
            if ($branchValue === null) {
                return ['ok' => false, 'error' => 'میز انتخابی در محدوده این کسب‌وکار نیست.'];
            }
            $branchId = (int) $branchValue;
        }

        $idempotencyKey = trim((string) ($input['idempotency_key'] ?? ''));
        if ($idempotencyKey !== '' && (strlen($idempotencyKey) > 128 || !preg_match('/^[A-Za-z0-9._:-]{8,128}$/', $idempotencyKey))) {
            return ['ok' => false, 'error' => 'کلید تکرارپذیری سفارش معتبر نیست.'];
        }
        $requestHash = null;
        if ($idempotencyKey !== '') {
            $canonicalItems = $wanted;
            ksort($canonicalItems);
            $requestHash = hash('sha256', json_encode([
                'menu_id' => $menuId, 'table_id' => $tableId, 'branch_id' => $branchId,
                'type' => $type, 'items' => $canonicalItems, 'note' => $note,
                'customer_phone' => $phone, 'customer_name' => $name,
            ], JSON_THROW_ON_ERROR));
            $existing = Database::one(
                'SELECT id,request_hash FROM orders WHERE tenant_id=? AND saas_product_id=? AND idempotency_key=? LIMIT 1',
                [$tenantId, $menuProductId, $idempotencyKey]
            );
            if ($existing !== null) {
                if (!hash_equals((string) ($existing['request_hash'] ?? ''), $requestHash)) {
                    return ['ok' => false, 'error' => 'این کلید تکرارپذیری قبلاً با محتوای متفاوت استفاده شده است.'];
                }
                $existingOrder = (new Order())->findForTenantProduct((int) $existing['id'], $tenantId, $menuProductId);
                if ($existingOrder === null) {
                    return ['ok' => false, 'error' => 'سفارش قبلی در محدوده محصول پیدا نشد.'];
                }
                return ['ok' => true, 'idempotent_replay' => true, 'order' => $existingOrder];
            }
        }
        if ((int) $menu['is_published'] !== 1) {
            return ['ok' => false, 'error' => 'منوی انتخابی منتشر نشده است.'];
        }
        if ($tableId !== null && !Database::scalar('SELECT id FROM dining_tables WHERE id=? AND tenant_id=? AND is_active=1', [$tableId, $tenantId])) {
            return ['ok' => false, 'error' => 'میز انتخابی معتبر نیست.'];
        }
        $allowedCount = (int) Database::scalar(
                    'SELECT COUNT(DISTINCT p.id) FROM products p JOIN categories c ON c.id = p.category_id AND c.tenant_id = p.tenant_id WHERE p.tenant_id = ? AND c.menu_id = ? AND c.is_active = 1 AND p.id IN (' . implode(',', array_fill(0, count($wanted), '?')) . ')',
                    array_merge([$tenantId, $menuId], array_keys($wanted))
                );
        if ($allowedCount !== count($wanted)) return ['ok' => false, 'error' => 'یکی از اقلام سفارش متعلق به منوی انتخاب‌شده نیست.'];

        $products = (new Product())->findManyForTenant(array_keys($wanted), $tenantId);
        if (count($products) !== count($wanted)) {
            return ['ok' => false, 'error' => 'یک یا چند قلم سبد خرید متعلق به این کسب‌وکار نیست.'];
        }


        $lines    = [];
        $subtotal = 0;
        foreach ($wanted as $productId => $qty) {
            $product = $products[$productId] ?? null;
            if ($product === null || (int) $product['is_available'] !== 1) {
                return ['ok' => false, 'error' => 'یکی از اقلام سبد خرید دیگر در دسترس نیست.'];
            }
            $unit = (int) $product['price'];
            $total = $unit * $qty;
            $subtotal += $total;
            $lines[] = [
                'product_id' => $productId,
                'name'       => (string) $product['name'],
                'unit_price' => $unit,
                'quantity'   => $qty,
                'total'      => $total,
            ];
        }

        if ($lines === []) {
            return ['ok' => false, 'error' => 'همهٔ اقلام سبد خرید ناموجود شده‌اند.'];
        }

        $customerId = null;
        if ($phone !== '') {
            $validated = Validator::validate(
                ['phone' => $phone, 'name' => $name],
                ['phone' => 'required|phone', 'name' => 'nullable|max:120'],
                ['phone' => 'شماره موبایل', 'name' => 'نام']
            );
            if (!$validated['valid']) {
                return ['ok' => false, 'error' => $validated['errors']['phone'] ?? 'شماره موبایل معتبر نیست.'];
            }
            $customer   = (new Customer())->findOrCreate($tenantId, (string) $validated['data']['phone'], $name);
            $customerId = (int) $customer['id'];
        }

        $pdo = Database::pdo();
        $pdo->beginTransaction();

        try {
            if ($idempotencyKey !== '') {
                $existingInTransaction=Database::one(
                    'SELECT id,request_hash FROM orders WHERE tenant_id=? AND saas_product_id=? AND idempotency_key=? FOR UPDATE',
                    [$tenantId,$menuProductId,$idempotencyKey]
                );
                if($existingInTransaction!==null) {
                    if(!hash_equals((string)($existingInTransaction['request_hash']??''),(string)$requestHash)) {
                        $pdo->rollBack();
                        return ['ok'=>false,'error'=>'این کلید تکرارپذیری قبلاً با محتوای متفاوت استفاده شده است.'];
                    }
                    $existingOrder=(new Order())->findForTenantProduct((int)$existingInTransaction['id'],$tenantId,$menuProductId);
                    if($existingOrder===null) {
                        $pdo->rollBack();
                        return ['ok'=>false,'error'=>'سفارش قبلی در محدوده محصول پیدا نشد.'];
                    }
                    $pdo->commit();
                    return ['ok'=>true,'idempotent_replay'=>true,'order'=>$existingOrder];
                }
            }
            (new QuotaService())->assertPublicOrderCanBePlaced($tenantId,$menuProductId);
            if ($tableId !== null) {
                $lockedTable = Database::one(
                    'SELECT id FROM dining_tables WHERE id=? AND tenant_id=? AND is_active=1 FOR UPDATE',
                    [$tableId, $tenantId]
                );
                if ($lockedTable === null) {
                    $pdo->rollBack();
                    return ['ok' => false, 'error' => 'میز انتخابی دیگر فعال یا معتبر نیست.'];
                }
                $maxOpen = max(1, (int) Database::scalar(
                    'SELECT `value` FROM settings WHERE `key` = \'max_open_orders_per_table\' LIMIT 1'
                ) ?: 5);
                if ((new Order())->openCountForTable($tableId) >= $maxOpen) {
                    $pdo->rollBack();
                    return ['ok' => false, 'error' => 'برای این میز چند سفارش باز ثبت شده است. کمی بعد دوباره تلاش کن.'];
                }
            }
            $code = self::uniqueOrderCode();
            $orderId = Database::insert(
                'INSERT INTO orders
                    (tenant_id, branch_id, menu_id, saas_product_id, idempotency_key, request_hash, table_id, customer_id, code, type, status,
                     subtotal, discount, total, points_earned, note, placed_at)
                 VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, \'pending\', ?, 0, ?, 0, ?, NOW())',
                [$tenantId, $branchId, $menuId, $menuProductId, $idempotencyKey !== '' ? $idempotencyKey : null, $requestHash, $tableId, $customerId, $code, $type, $subtotal, $subtotal, $note]
            );

            foreach ($lines as $line) {
                Database::run(
                    'INSERT INTO order_items (order_id, product_id, name, unit_price, quantity, total)
                     VALUES (?, ?, ?, ?, ?, ?)',
                    [$orderId, $line['product_id'], $line['name'], $line['unit_price'], $line['quantity'], $line['total']]
                );
            }

            $pdo->commit();
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) $pdo->rollBack();
            if ($idempotencyKey !== '' && $e instanceof \PDOException && ((string)$e->getCode()==='40001'||in_array((int)($e->errorInfo[1]??0),[1205,1213],true))) {
                for($attempt=1;$attempt<=4;$attempt++){
                    usleep(25000*$attempt);
                    $concurrent=Database::one('SELECT id,request_hash FROM orders WHERE tenant_id=? AND saas_product_id=? AND idempotency_key=? LIMIT 1',[$tenantId,$menuProductId,$idempotencyKey]);
                    if($concurrent===null)continue;
                    if(!hash_equals((string)($concurrent['request_hash']??''),(string)$requestHash))return ['ok'=>false,'error'=>'این کلید تکرارپذیری قبلاً با محتوای متفاوت استفاده شده است.'];
                    $concurrentOrder=(new Order())->findForTenantProduct((int)$concurrent['id'],$tenantId,$menuProductId);
                    if($concurrentOrder!==null)return ['ok'=>true,'idempotent_replay'=>true,'order'=>$concurrentOrder];
                }
            }
            if ($idempotencyKey !== '') {
                $existing = Database::one(
                    'SELECT id,request_hash FROM orders WHERE tenant_id=? AND saas_product_id=? AND idempotency_key=? LIMIT 1',
                    [$tenantId, $menuProductId, $idempotencyKey]
                );
                if ($existing !== null) {
                    if (!hash_equals((string) ($existing['request_hash'] ?? ''), (string) $requestHash)) {
                        return ['ok' => false, 'error' => 'این کلید تکرارپذیری قبلاً با محتوای متفاوت استفاده شده است.'];
                    }
                    $existingOrder = (new Order())->findForTenantProduct((int) $existing['id'], $tenantId, $menuProductId);
                    if ($existingOrder !== null) {
                        return ['ok' => true, 'idempotent_replay' => true, 'order' => $existingOrder];
                    }
                }
            }
            Logger::error('Order placement failed', ['message' => $e->getMessage()]);
            return ['ok' => false, 'error' => 'ثبت سفارش انجام نشد. دوباره تلاش کن.'];
        }

        if ($actorUserId !== null) {
            \App\Models\AuditLog::record('order.created', $actorUserId, $tenantId, ['total' => $subtotal], 'order', $orderId);
        }

        $order = (new Order())->findForTenant($orderId, $tenantId);

        return ['ok' => true, 'idempotent_replay' => false, 'order' => $order ?? ['id' => $orderId, 'code' => $code, 'total' => $subtotal]];
    }

    /**
     * Correct a pending order using catalog prices and items from its own product menu.
     * Discounts are deliberately rejected here until financial policy is approved.
     * @return array{ok:bool,order?:array,error?:string}
     */
    public static function updateItems(int $orderId,int $tenantId,int $productId,int $branchId,array $rawItems,int $actorUserId): array
    {
        if($orderId<1||$productId<1||$branchId<0||$rawItems===[]||count($rawItems)>self::MAX_LINES){
            return ['ok'=>false,'error'=>'سبد اصلاح‌شده معتبر نیست.'];
        }
        $wanted=[];
        foreach($rawItems as $line){
            if(!is_array($line))return ['ok'=>false,'error'=>'قلم سفارش نامعتبر است.'];
            $id=(int)($line['id']??$line['product_id']??0);$qty=(int)($line['qty']??$line['quantity']??0);
            if($id<1||$qty<1||$qty>self::MAX_QTY_PER_LINE)return ['ok'=>false,'error'=>'شناسه یا تعداد قلم سفارش معتبر نیست.'];
            $wanted[$id]=($wanted[$id]??0)+$qty;
            if($wanted[$id]>self::MAX_QTY_PER_LINE)return ['ok'=>false,'error'=>'تعداد یک قلم سفارش بیش از حد مجاز است.'];
        }
        if($wanted===[]||array_sum($wanted)>self::MAX_TOTAL_QTY)return ['ok'=>false,'error'=>'تعداد اقلام سفارش از محدوده مجاز خارج است.'];
        $pdo=Database::pdo();$pdo->beginTransaction();
        try{
            $order=Database::one(
                'SELECT id,menu_id,status,discount FROM orders WHERE id=? AND tenant_id=? AND saas_product_id=? AND branch_id=? FOR UPDATE',
                [$orderId,$tenantId,$productId,$branchId]
            );
            if(!$order)throw new \DomainException('سفارش در محدوده محصول و شعبه انتخاب‌شده پیدا نشد.');
            if((string)$order['status']!=='pending')throw new \DomainException('اصلاح اقلام فقط پیش از تأیید سفارش مجاز است.');
            if(Database::scalar('SELECT id FROM hospitality_kitchen_tickets WHERE order_id=? AND tenant_id=? AND product_id=? AND branch_id=? LIMIT 1',[$orderId,$tenantId,$productId,$branchId])){
                throw new \DomainException('پس از ورود سفارش به صف آشپزخانه، اصلاح مستقیم اقلام مجاز نیست.');
            }
            if((int)$order['discount']!==0)throw new \DomainException('سفارشی که تخفیف مالی دارد تا تعیین سیاست مالی قابل اصلاح نیست.');
            $menu=Database::one('SELECT id FROM menus WHERE id=? AND tenant_id=? AND saas_product_id=?',[(int)$order['menu_id'],$tenantId,$productId]);
            if(!$menu)throw new \DomainException('منوی سفارش دیگر متعلق به محصول انتخاب‌شده نیست.');
            $existingLines=Database::all('SELECT product_id,name,unit_price,quantity,total FROM order_items WHERE order_id=? ORDER BY product_id,id FOR UPDATE',[$orderId]);
            $existingMap=[];
            foreach($existingLines as $existingLine)$existingMap[(int)$existingLine['product_id']]=(int)$existingLine['quantity'];
            ksort($existingMap);$requestedMap=$wanted;ksort($requestedMap);
            if($existingMap===$requestedMap){
                $pdo->commit();
                return ['ok'=>true,'idempotent_replay'=>true,'order'=>(new Order())->findForTenantProduct($orderId,$tenantId,$productId)??['id'=>$orderId]];
            }
            $beforeSnapshot=array_map(static fn(array $line):array=>[
                'product_id'=>(int)$line['product_id'],'name'=>(string)$line['name'],
                'unit_price'=>(int)$line['unit_price'],'quantity'=>(int)$line['quantity'],'total'=>(int)$line['total'],
            ],$existingLines);
            $allowed=(int)Database::scalar(
                'SELECT COUNT(DISTINCT p.id) FROM products p JOIN categories c ON c.id=p.category_id AND c.tenant_id=p.tenant_id
                 WHERE p.tenant_id=? AND c.menu_id=? AND c.is_active=1 AND p.id IN ('.implode(',',array_fill(0,count($wanted),'?')).')',
                array_merge([$tenantId,(int)$order['menu_id']],array_keys($wanted))
            );
            if($allowed!==count($wanted))throw new \DomainException('یک یا چند قلم متعلق به منوی سفارش نیست.');
            $products=(new Product())->findManyForTenant(array_keys($wanted),$tenantId);
            if(count($products)!==count($wanted))throw new \DomainException('یک یا چند قلم به این کسب‌وکار تعلق ندارد.');
            $lines=[];$subtotal=0;
            foreach($wanted as $id=>$qty){
                $product=$products[$id]??null;
                if(!$product||(int)$product['is_available']!==1)throw new \DomainException('یکی از اقلام سفارش دیگر در دسترس نیست.');
                $unit=(int)$product['price'];$lineTotal=$unit*$qty;$subtotal+=$lineTotal;
                $lines[]=['id'=>$id,'name'=>(string)$product['name'],'unit'=>$unit,'qty'=>$qty,'total'=>$lineTotal];
            }
            Database::run('DELETE FROM order_items WHERE order_id=?',[$orderId]);
            foreach($lines as $line)Database::run(
                'INSERT INTO order_items(order_id,product_id,name,unit_price,quantity,total) VALUES(?,?,?,?,?,?)',
                [$orderId,$line['id'],$line['name'],$line['unit'],$line['qty'],$line['total']]
            );
            Database::run(
                'UPDATE orders SET subtotal=?,total=? WHERE id=? AND tenant_id=? AND saas_product_id=? AND branch_id=? AND status=\'pending\'',
                [$subtotal,$subtotal,$orderId,$tenantId,$productId,$branchId]
            );
            $afterSnapshot=array_map(static fn(array $line):array=>[
                'product_id'=>$line['id'],'name'=>$line['name'],'unit_price'=>$line['unit'],
                'quantity'=>$line['qty'],'total'=>$line['total'],
            ],$lines);
            Database::run(
                'INSERT INTO audit_events(tenant_id,actor_user_id,event_key,subject_type,subject_id,payload_json) VALUES(?,?,?,?,?,?)',
                [$tenantId,$actorUserId,'order.items.corrected','order',$orderId,json_encode([
                    'product_id'=>$productId,'branch_id'=>$branchId,
                    'before'=>$beforeSnapshot,'after'=>$afterSnapshot,'subtotal'=>$subtotal,
                ],JSON_THROW_ON_ERROR)]
            );
            $pdo->commit();
            return ['ok'=>true,'idempotent_replay'=>false,'order'=>(new Order())->findForTenantProduct($orderId,$tenantId,$productId)??['id'=>$orderId,'total'=>$subtotal]];
        }catch(Throwable $error){
            if($pdo->inTransaction())$pdo->rollBack();
            if($error instanceof \DomainException)return ['ok'=>false,'error'=>$error->getMessage()];
            Logger::error('Order item correction failed',['message'=>$error->getMessage()]);
            return ['ok'=>false,'error'=>'اصلاح سفارش انجام نشد.'];
        }
    }

    /**
     * Move an order through the allowed state machine.
     * @return array{ok: bool, error?: string}
     */
    public static function updateStatus(int $orderId, int $tenantId, string $status, int $actorUserId, ?int $productId = null, ?int $branchId = null, ?TenantContext $context = null): array
    {
        $order = $productId !== null
            ? ($branchId !== null
                ? Database::one('SELECT * FROM orders WHERE id=? AND tenant_id=? AND saas_product_id=? AND branch_id=? LIMIT 1',[$orderId,$tenantId,$productId,$branchId])
                : Database::one('SELECT * FROM orders WHERE id=? AND tenant_id=? AND saas_product_id=? LIMIT 1',[$orderId,$tenantId,$productId]))
            : (new Order())->findForTenant($orderId, $tenantId);
        if ($order === null) {
            return ['ok' => false, 'error' => 'سفارش پیدا نشد.'];
        }
        if (!in_array($status, Order::STATUSES, true)) {
            return ['ok' => false, 'error' => 'وضعیت نامعتبر است.'];
        }

        $current = (string) $order['status'];
        $allowed = self::STATUS_TRANSITIONS;

        if ($productId === null) {
            if ($status === $current) return ['ok' => true];
            if (!in_array($status, $allowed[$current] ?? [], true)) {
                return ['ok' => false, 'error' => 'تغییر وضعیت از «' . (Order::STATUS_LABELS[$current] ?? $current) . '» به این وضعیت مجاز نیست.'];
            }
        }

        $pdo = Database::pdo();
        $pdo->beginTransaction();

        try {
            if ($productId !== null) {
                $lockSql='SELECT * FROM orders WHERE id=? AND tenant_id=? AND saas_product_id=?';
                $lockParams=[$orderId,$tenantId,$productId];
                if($branchId!==null){$lockSql.=' AND branch_id=?';$lockParams[]=$branchId;}
                $lockedOrder=Database::one($lockSql.' FOR UPDATE',$lockParams);
                if($lockedOrder===null){
                    $pdo->rollBack();
                    return ['ok'=>false,'error'=>'سفارش در محدوده محصول انتخاب‌شده پیدا نشد.'];
                }
                $order=$lockedOrder;
                $current=(string)$order['status'];
                if($status===$current){
                    $pdo->commit();
                    return ['ok'=>true];
                }
                if(!in_array($status,$allowed[$current]??[],true)){
                    $pdo->rollBack();
                    return ['ok'=>false,'error'=>'تغییر وضعیت از «'.(Order::STATUS_LABELS[$current]??$current).'» به این وضعیت مجاز نیست.'];
                }
                $ticketSql='SELECT id FROM hospitality_kitchen_tickets WHERE tenant_id=? AND product_id=? AND order_id=?';
                $ticketParams=[$tenantId,$productId,$orderId];
                if($branchId!==null){$ticketSql.=' AND branch_id=?';$ticketParams[]=$branchId;}
                if(Database::one($ticketSql.' FOR UPDATE',$ticketParams)!==null){
                    $pdo->rollBack();
                    return ['ok'=>false,'error'=>'پس از ایجاد Kitchen Ticket، وضعیت سفارش فقط از مسیر گردش کار آشپزخانه تغییر می‌کند.'];
                }
            }
            $updateSql='UPDATE orders SET status=?,completed_at=? WHERE id=? AND tenant_id=? AND status=?';
            $updateParams=[$status,$status==='completed'?date('Y-m-d H:i:s'):null,$orderId,$tenantId,$current];
            if($productId!==null){$updateSql.=' AND saas_product_id=?';$updateParams[]=$productId;if($branchId!==null){$updateSql.=' AND branch_id=?';$updateParams[]=$branchId;}}
            $affected=Database::run($updateSql,$updateParams)->rowCount();

            if ($affected === 0) {
                $pdo->rollBack();

                return ['ok' => false, 'error' => 'این سفارش هم‌زمان توسط کاربر دیگری تغییر کرد. صفحه را تازه کن.'];
            }

            $points = 0;
            $customerId = (int) ($order['customer_id'] ?? 0);
            if ($status === 'completed' && $customerId > 0 && (int) $order['points_earned'] === 0) {
                $points = LoyaltyService::awardForOrder(
                    $tenantId,
                    $customerId,
                    $orderId,
                    (int) $order['total']
                );
                if ($points > 0) {
                    Database::run('UPDATE orders SET points_earned = ? WHERE id = ?', [$points, $orderId]);
                }
            }

            if ($context !== null) {
                (new WorkflowReportingService())->recordTransition(
                    $context,
                    'order',
                    $orderId,
                    'status.changed',
                    $current,
                    $status,
                    ''
                );
            }
            $pdo->commit();
        } catch (Throwable $e) {
            $pdo->rollBack();
            Logger::error('Order status update failed', ['message' => $e->getMessage()]);

            return ['ok' => false, 'error' => 'تغییر وضعیت ثبت نشد.'];
        }

        \App\Models\AuditLog::record(
            'order.status',
            $actorUserId,
            $tenantId,
            ['from' => $current, 'to' => $status],
            'order',
            $orderId
        );

        return ['ok' => true];
    }

    /** Best-effort uniqueness; the column has a UNIQUE index as the real guard. */
    private static function uniqueOrderCode(): string
    {
        for ($i = 0; $i < 5; $i++) {
            $code = Code::reference('MN-', 8);
            if ((int) Database::scalar('SELECT COUNT(*) FROM orders WHERE code = ?', [$code]) === 0) {
                return $code;
            }
        }

        return Code::reference('MN-', 12);
    }
}
