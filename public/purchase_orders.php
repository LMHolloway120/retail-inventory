<?php
require __DIR__.'/../src/bootstrap.php';

$u=require_user();
$pdo=db();
$error='';

if ($_SERVER['REQUEST_METHOD']==='POST') {
    verify_csrf();
    require_admin($u);

    try {
        $action=$_POST['action']??'';

        if ($action==='create_order') {
            $supplierId=filter_var(
                $_POST['supplier_id']??0,
                FILTER_VALIDATE_INT
            );

            $products=$_POST['product_id']??[];
            $quantities=$_POST['quantity']??[];
            $costs=$_POST['unit_cost']??[];

            if (!$supplierId || !is_array($products) ||
                !is_array($quantities) || !is_array($costs)) {
                throw new InvalidArgumentException('Invalid order information.');
            }

            $pdo->beginTransaction();

            $q=$pdo->prepare(
                'SELECT id FROM suppliers
                 WHERE id=? AND active=1 FOR UPDATE'
            );
            $q->execute([$supplierId]);

            if (!$q->fetch()) {
                throw new InvalidArgumentException('Select an active supplier.');
            }

            $pdo->prepare(
                'INSERT INTO purchase_orders(supplier_id,user_id)
                 VALUES(?,?)'
            )->execute([$supplierId,$u['id']]);

            $orderId=$pdo->lastInsertId();
            $count=0;
            $seen=[];

            foreach ($products as $i=>$product) {
                if ($product==='') {
                    continue;
                }

                $productId=filter_var($product,FILTER_VALIDATE_INT);
                $quantity=filter_var(
                    $quantities[$i]??'',
                    FILTER_VALIDATE_INT
                );
                $cost=$costs[$i]??'';

                if (!$productId || !$quantity ||
                    $quantity<1 || $quantity>1000000 ||
                    !preg_match('/^\d{1,8}(\.\d{1,2})?$/D',$cost)) {
                    throw new InvalidArgumentException(
                        'Check product, quantity and unit cost.'
                    );
                }

                if (isset($seen[$productId])) {
                    throw new InvalidArgumentException(
                        'Select each product only once.'
                    );
                }

                $seen[$productId]=true;

                $q=$pdo->prepare(
                    'SELECT id FROM products
                     WHERE id=? AND active=1 FOR UPDATE'
                );
                $q->execute([$productId]);

                if (!$q->fetch()) {
                    throw new InvalidArgumentException(
                        'Selected product is unavailable.'
                    );
                }

                $pdo->prepare(
                    'INSERT INTO purchase_order_items
                     (purchase_order_id,product_id,quantity,unit_cost)
                     VALUES(?,?,?,?)'
                )->execute([
                    $orderId,
                    $productId,
                    $quantity,
                    $cost
                ]);

                $count++;
            }

            if (!$count) {
                throw new InvalidArgumentException(
                    'Add at least one product.'
                );
            }

            $pdo->commit();
            $_SESSION['flash']='Purchase order created successfully.';

        } elseif ($action==='receive_order' ||
                  $action==='cancel_order') {

            $orderId=filter_var(
                $_POST['order_id']??0,
                FILTER_VALIDATE_INT
            );

            if (!$orderId) {
                throw new InvalidArgumentException('Invalid order.');
            }

            $pdo->beginTransaction();

            $q=$pdo->prepare(
                'SELECT * FROM purchase_orders
                 WHERE id=? FOR UPDATE'
            );
            $q->execute([$orderId]);
            $order=$q->fetch();

            if (!$order || $order['status']!=='pending') {
                throw new InvalidArgumentException(
                    'Only pending orders can be changed.'
                );
            }

            if ($action==='receive_order') {

                $q=$pdo->prepare(
                    'SELECT * FROM purchase_order_items
                     WHERE purchase_order_id=?
                     ORDER BY product_id'
                );
                $q->execute([$orderId]);
                $items=$q->fetchAll();

                if (!$items) {
                    throw new InvalidArgumentException(
                        'Purchase order has no products.'
                    );
                }

                foreach ($items as $item) {

                    $q=$pdo->prepare(
                        'SELECT quantity FROM products
                         WHERE id=? AND active=1 FOR UPDATE'
                    );
                    $q->execute([$item['product_id']]);
                    $product=$q->fetch();

                    if (!$product ||
                        $product['quantity']+$item['quantity']>2147483647) {
                        throw new InvalidArgumentException(
                            'Product unavailable or invalid stock quantity.'
                        );
                    }

                    $pdo->prepare(
                        'UPDATE products
                         SET quantity=quantity+?
                         WHERE id=?'
                    )->execute([
                        $item['quantity'],
                        $item['product_id']
                    ]);

                    $pdo->prepare(
                        'INSERT INTO stock_movements
                         (product_id,user_id,delta,reason)
                         VALUES(?,?,?,?)'
                    )->execute([
                        $item['product_id'],
                        $u['id'],
                        $item['quantity'],
                        'Received purchase order #'.$orderId
                    ]);
                }

                $pdo->prepare(
                    "UPDATE purchase_orders
                     SET status='received',
                         received_at=CURRENT_TIMESTAMP
                     WHERE id=?"
                )->execute([$orderId]);

                $_SESSION['flash']=
                    'Purchase order received. Inventory updated successfully.';

            } else {

                $pdo->prepare(
                    "UPDATE purchase_orders
                     SET status='cancelled'
                     WHERE id=?"
                )->execute([$orderId]);

                $_SESSION['flash']=
                    'Purchase order cancelled successfully.';
            }

            $pdo->commit();

        } else {
            throw new InvalidArgumentException('Unknown operation.');
        }

        header('Location: /purchase_orders.php');
        exit;

    } catch (Throwable $ex) {

        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }

        if ($ex instanceof InvalidArgumentException) {
            $error=$ex->getMessage();
        } else {
            error_log($ex->getMessage());
            $error='Purchase order operation failed.';
        }
    }
}

$flash=$_SESSION['flash']??'';
unset($_SESSION['flash']);

$suppliers=$pdo->query(
    'SELECT id,name FROM suppliers
     WHERE active=1 ORDER BY name'
)->fetchAll();

$products=$pdo->query(
    'SELECT id,sku,name FROM products
     WHERE active=1 ORDER BY name'
)->fetchAll();

$orders=$pdo->query(
    'SELECT po.*,s.name AS supplier_name,
     COALESCE(
        (SELECT SUM(i.quantity*i.unit_cost)
         FROM purchase_order_items i
         WHERE i.purchase_order_id=po.id),0
     ) AS total
     FROM purchase_orders po
     JOIN suppliers s ON s.id=po.supplier_id
     ORDER BY po.id DESC'
)->fetchAll();

function order_hidden(string $action): void {
    echo '<input type="hidden" name="csrf" value="'.e(csrf()).'">';
    echo '<input type="hidden" name="action" value="'.e($action).'">';
}
?>
<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width,initial-scale=1">
    <title>Stockroom | Purchase Orders</title>
    <link rel="stylesheet" href="/style.css">
</head>
<body>

<header>
    <strong>Stockroom <small> / retail inventory</small></strong>

    <nav>
        <a href="/">Catalog</a>
        <a href="/?page=history">Stock history</a>
        <a href="/?page=suppliers">Suppliers</a>
        <a href="/purchase_orders.php">Purchase orders</a>

        <?php if($u['role']==='admin'): ?>
            <a href="/?page=users">Users</a>
        <?php endif; ?>

        <form method="post" action="/">
            <?php order_hidden('logout'); ?>
            <button class="secondary">Sign out</button>
        </form>
    </nav>
</header>

<main>

<?php if($error): ?>
    <p class="error" role="alert"><?=e($error)?></p>
<?php endif; ?>

<?php if($flash): ?>
    <p class="success" role="status"><?=e($flash)?></p>
<?php endif; ?>

<h1>Purchase order management</h1>

<?php if($u['role']==='admin'): ?>

<section class="panel">

    <h2>Create purchase order</h2>

    <form method="post">

        <?php order_hidden('create_order'); ?>

        <label>Supplier
            <select name="supplier_id" required>
                <option value="">Select supplier</option>

                <?php foreach($suppliers as $s): ?>
                    <option value="<?=e($s['id'])?>">
                        <?=e($s['name'])?>
                    </option>
                <?php endforeach; ?>

            </select>
        </label>

        <h3>Order items</h3>

        <p>Select products and enter their quantities and unit costs.
           Leave unused rows empty.</p>

        <?php for($i=0;$i<5;$i++): ?>

        <div class="fields">

            <label>Product
                <select name="product_id[]">
                    <option value="">Select product</option>

                    <?php foreach($products as $p): ?>
                        <option value="<?=e($p['id'])?>">
                            <?=e($p['name'])?> (<?=e($p['sku'])?>)
                        </option>
                    <?php endforeach; ?>

                </select>
            </label>

            <label>Quantity
                <input type="number"
                       name="quantity[]"
                       min="1"
                       max="1000000">
            </label>

            <label>Unit cost ($)
                <input type="number"
                       name="unit_cost[]"
                       min="0"
                       step="0.01">
            </label>

        </div>

        <?php endfor; ?>

        <button>Create purchase order</button>

    </form>

</section>

<?php endif; ?>

<section class="panel">

    <h2>Purchase order history</h2>

    <div class="scroll">

        <table>

            <tr>
                <th>Order ID</th>
                <th>Supplier</th>
                <th>Products</th>
                <th>Total cost</th>
                <th>Status</th>
                <th>Created</th>
                <th>Received</th>
                <th>Actions</th>
            </tr>

            <?php foreach($orders as $order): ?>

            <?php
            $q=$pdo->prepare(
                'SELECT i.*,p.name
                 FROM purchase_order_items i
                 JOIN products p ON p.id=i.product_id
                 WHERE i.purchase_order_id=?'
            );
            $q->execute([$order['id']]);
            $items=$q->fetchAll();
            ?>

            <tr>

                <td>#<?=e($order['id'])?></td>

                <td><?=e($order['supplier_name'])?></td>

                <td>
                    <?php foreach($items as $item): ?>
                        <div>
                            <?=e($item['name'])?>
                            x <?=e($item['quantity'])?>
                            @ $<?=e($item['unit_cost'])?>
                        </div>
                    <?php endforeach; ?>
                </td>

                <td>$<?=e(number_format((float)$order['total'],2))?></td>

                <td><?=e(ucfirst($order['status']))?></td>

                <td><?=e($order['created_at'])?></td>

                <td><?=e($order['received_at']??'-')?></td>

                <td>

                    <?php if($u['role']==='admin' &&
                             $order['status']==='pending'): ?>

                    <form method="post">

                        <?php order_hidden('receive_order'); ?>

                        <input type="hidden"
                               name="order_id"
                               value="<?=e($order['id'])?>">

                        <button>Receive</button>

                    </form>

                    <form method="post">

                        <?php order_hidden('cancel_order'); ?>

                        <input type="hidden"
                               name="order_id"
                               value="<?=e($order['id'])?>">

                        <button class="secondary">Cancel</button>

                    </form>

                    <?php else: ?>

                        -

                    <?php endif; ?>

                </td>

            </tr>

            <?php endforeach; ?>

            <?php if(!$orders): ?>

            <tr>
                <td colspan="8">No purchase orders found.</td>
            </tr>

            <?php endif; ?>

        </table>

    </div>

</section>

</main>
</body>
</html>