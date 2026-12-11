<?php
require __DIR__.'/../src/bootstrap.php';
require __DIR__.'/../src/sales.php';

$page=$_GET['page']??'catalog';
$error='';
$u=user();

if ($_SERVER['REQUEST_METHOD']==='POST') {
    verify_csrf();

    try {
        $action=$_POST['action']??'';

        if ($action==='login') {
            $q=db()->prepare('SELECT id,password_hash FROM users WHERE email=? AND active=1');
            $q->execute([strtolower(trim($_POST['email']??''))]);
            $row=$q->fetch();

            if (!$row || !password_verify($_POST['password']??'', $row['password_hash'])) {
                usleep(350000);
                throw new InvalidArgumentException('Invalid email or password.');
            }

            session_regenerate_id(true);
            $_SESSION=['uid'=>$row['id']];
            redirect();
        }

        $u=require_user();

        if ($action==='logout') {
            $_SESSION=[];
            session_destroy();
            redirect('login');
        }

        if ($action==='checkout') {
            $key=is_string($_POST['request_key']??null) ? $_POST['request_key'] : '';
            if (!isset($_SESSION['checkout_keys'][$key])) throw new InvalidArgumentException('Reload checkout before submitting.');
            $saleId=complete_sale(db(),(int)$u['id'],cart_quantities($_POST['quantities']??null),$key);
            $_SESSION['flash']='Sale #'.$saleId.' recorded. Inventory and reports updated.';
            redirect('sales&sale='.$saleId);
        }
        if ($action==='product') {
            require_admin($u);

            $id=filter_var($_POST['id']??0,FILTER_VALIDATE_INT);
            $sku=trim($_POST['sku']??'');
            $name=trim($_POST['name']??'');
            $category=trim($_POST['category']??'');
            $price=$_POST['price']??'';
            $reorder=filter_var($_POST['reorder']??'',FILTER_VALIDATE_INT);

            if ($id===false || $id<0 ||
                !preg_match('/^[A-Za-z0-9_-]{1,64}$/D',$sku) ||
                !$name || strlen($name)>150 ||
                !$category || strlen($category)>100 ||
                !preg_match('/^\d{1,8}(\.\d{1,2})?$/D',$price) ||
                $reorder===false || $reorder<0) {
                throw new InvalidArgumentException('Check all product fields.');
            }

            if ($id) {
                db()->prepare(
                    'UPDATE products SET sku=?,name=?,category=?,price=?,reorder_level=? WHERE id=? AND active=1'
                )->execute([$sku,$name,$category,$price,$reorder,$id]);
            } else {
                db()->prepare(
                    'INSERT INTO products(sku,name,category,price,reorder_level) VALUES(?,?,?,?,?)'
                )->execute([$sku,$name,$category,$price,$reorder]);
            }

            $_SESSION['flash']='Product saved.';
            redirect();
        }

        if ($action==='archive') {
            require_admin($u);

            db()->prepare(
                'UPDATE products SET active=0 WHERE id=? AND quantity=0'
            )->execute([(int)$_POST['id']]);

            $_SESSION['flash']='Archive requested. Only zero-stock products can be archived.';
            redirect();
        }

        if ($action==='stock') {
            $delta=filter_var($_POST['delta']??'',FILTER_VALIDATE_INT);

            if ($delta===false) {
                throw new InvalidArgumentException('Quantity change must be an integer.');
            }

            adjust_stock(
                db(),
                (int)$_POST['id'],
                (int)$u['id'],
                $delta,
                trim($_POST['reason']??'')
            );

            $_SESSION['flash']='Stock updated.';
            redirect();
        }

        if ($action==='create_user') {
            require_admin($u);

            $email=strtolower(trim($_POST['email']??''));
            $pw=$_POST['password']??'';
            $role=$_POST['role']??'';

            if (!filter_var($email,FILTER_VALIDATE_EMAIL) ||
                strlen($email)>254 ||
                strlen($pw)<12 ||
                strlen($pw)>72 ||
                !in_array($role,['admin','staff'],true)) {
                throw new InvalidArgumentException(
                    'Provide a valid email, role and password (12-72 bytes).'
                );
            }

            db()->prepare(
                'INSERT INTO users(email,password_hash,role) VALUES(?,?,?)'
            )->execute([
                $email,
                password_hash($pw,PASSWORD_DEFAULT),
                $role
            ]);

            $_SESSION['flash']='User created.';
            redirect('users');
        }

        // Module 3: Supplier management

        if ($action==='create_supplier' || $action==='update_supplier') {
            require_admin($u);

            $name=trim($_POST['name']??'');
            $email=trim($_POST['email']??'');
            $phone=trim($_POST['phone']??'');
            $address=trim($_POST['address']??'');

            if (!$name || strlen($name)>150 ||
                strlen($email)>254 ||
                strlen($phone)>30 ||
                strlen($address)>255) {
                throw new InvalidArgumentException('Check all supplier fields.');
            }

            if ($email!=='' && !filter_var($email,FILTER_VALIDATE_EMAIL)) {
                throw new InvalidArgumentException('Enter a valid supplier email.');
            }

            if ($action==='update_supplier') {
                $id=filter_var($_POST['id']??0,FILTER_VALIDATE_INT);

                if ($id===false || $id<=0) {
                    throw new InvalidArgumentException('Invalid supplier ID.');
                }

                $q=db()->prepare(
                    'SELECT id FROM suppliers WHERE id=? AND active=1'
                );
                $q->execute([$id]);

                if (!$q->fetch()) {
                    throw new InvalidArgumentException('Supplier not found.');
                }

                db()->prepare(
                    'UPDATE suppliers SET name=?,email=?,phone=?,address=?
                     WHERE id=? AND active=1'
                )->execute([$name,$email,$phone,$address,$id]);

                $_SESSION['flash']='Supplier updated successfully.';
            } else {
                db()->prepare(
                    'INSERT INTO suppliers(name,email,phone,address)
                     VALUES(?,?,?,?)'
                )->execute([$name,$email,$phone,$address]);

                $_SESSION['flash']='Supplier added successfully.';
            }

            redirect('suppliers');
        }

        if ($action==='archive_supplier') {
            require_admin($u);

            $id=filter_var($_POST['id']??0,FILTER_VALIDATE_INT);

            if ($id===false || $id<=0) {
                throw new InvalidArgumentException('Invalid supplier ID.');
            }

            $q=db()->prepare(
                'UPDATE suppliers SET active=0 WHERE id=? AND active=1'
            );
            $q->execute([$id]);

            if (!$q->rowCount()) {
                throw new InvalidArgumentException('Active supplier not found.');
            }

            $_SESSION['flash']='Supplier archived successfully.';
            redirect('suppliers');
        }

        throw new InvalidArgumentException('Unknown operation.');

    } catch(InvalidArgumentException $ex) {
        $error=$ex->getMessage();
    } catch(PDOException $ex) {
        error_log($ex->getMessage());
        $error='Database operation failed. Check the submitted information.';
    }
}

if (!$u) {
    $page='login';
}

if (in_array($page,['users','reports'],true) && $u) {
    require_admin($u);
}

$flash=$_SESSION['flash']??'';
unset($_SESSION['flash']);

function hidden(string $action): void {
    echo '<input type="hidden" name="csrf" value="'.e(csrf()).'">';
    echo '<input type="hidden" name="action" value="'.e($action).'">';
}
?>
<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width,initial-scale=1">
    <title>Stockroom | Inventory</title>
    <link rel="stylesheet" href="/style.css">
</head>
<body>

<header>
    <strong>Stockroom <small> / retail inventory</small></strong>

    <?php if($u): ?>
    <nav>
        <a href="/">Catalog</a>
        <a href="/?page=checkout">Checkout</a>
        <a href="/?page=sales">Sales</a>
        <a href="/?page=history">Stock history</a>
        <a href="/?page=suppliers">Suppliers</a>
        <a href="/purchase_orders.php">Purchase orders</a>
        <?php if($u['role']==='admin'): ?>
            <a href="/?page=reports">Reports</a>
            <a href="/?page=users">Users</a>
        <?php endif; ?>

        <form method="post">
            <?php hidden('logout'); ?>
            <button class="secondary">Sign out</button>
        </form>
    </nav>
    <?php endif; ?>
</header>

<main>

<?php if($error): ?>
    <p class="error" role="alert"><?=e($error)?></p>
<?php endif; ?>

<?php if($flash): ?>
    <p class="success" role="status"><?=e($flash)?></p>
<?php endif; ?>


<?php if($page==='login'): ?>

<section class="panel login">
    <p class="eyebrow">SECURE WORKSPACE</p>
    <h1>Welcome back.</h1>
    <p>Sign in to manage your store inventory.</p>

    <form method="post">
        <?php hidden('login'); ?>

        <label>Email
            <input name="email" type="email" required autocomplete="username">
        </label>

        <label>Password
            <input name="password" type="password" required autocomplete="current-password">
        </label>

        <button>Sign in</button>
    </form>
</section>


<?php elseif($page==='users'): ?>

<h1>User management</h1>

<section class="panel">
    <h2>Create account</h2>

    <form method="post" class="fields">
        <?php hidden('create_user'); ?>

        <label>Email
            <input type="email" name="email" required>
        </label>

        <label>Temporary password
            <input type="password" name="password" minlength="12" maxlength="72" required>
        </label>

        <label>Role
            <select name="role">
                <option>staff</option>
                <option>admin</option>
            </select>
        </label>

        <button>Create user</button>
    </form>
</section>

<section class="panel">
    <h2>Accounts</h2>

    <table>
        <tr>
            <th>Email</th>
            <th>Role</th>
            <th>Active</th>
        </tr>

        <?php foreach(db()->query('SELECT email,role,active FROM users ORDER BY email') as $r): ?>
        <tr>
            <td><?=e($r['email'])?></td>
            <td><?=e($r['role'])?></td>
            <td><?=$r['active']?'Yes':'No'?></td>
        </tr>
        <?php endforeach; ?>
    </table>
</section>


<?php elseif($page==='history'): ?>

<h1>Stock movement history</h1>

<section class="panel scroll">
    <table>
        <tr>
            <th>Date</th>
            <th>SKU</th>
            <th>Change</th>
            <th>Reason</th>
            <th>User</th>
        </tr>

        <?php foreach(db()->query(
            'SELECT m.*,p.sku,u.email
             FROM stock_movements m
             JOIN products p ON p.id=m.product_id
             JOIN users u ON u.id=m.user_id
             ORDER BY m.id DESC LIMIT 200'
        ) as $r): ?>

        <tr>
            <td><?=e($r['created_at'])?></td>
            <td><?=e($r['sku'])?></td>
            <td><?=e($r['delta'])?></td>
            <td><?=e($r['reason'])?></td>
            <td><?=e($r['email'])?></td>
        </tr>

        <?php endforeach; ?>
    </table>
</section>


<?php elseif($page==='suppliers'): ?>

<h1>Supplier management</h1>

<?php if($u['role']==='admin'): ?>

<?php
$supplierEdit=null;

if(isset($_GET['edit_supplier'])) {
    $q=db()->prepare(
        'SELECT * FROM suppliers WHERE id=? AND active=1'
    );
    $q->execute([(int)$_GET['edit_supplier']]);
    $supplierEdit=$q->fetch();
}
?>

<section class="panel">
    <h2><?=$supplierEdit?'Edit supplier':'Add supplier'?></h2>

    <form method="post" class="fields">

        <?php hidden($supplierEdit?'update_supplier':'create_supplier'); ?>

        <input type="hidden" name="id" value="<?=e($supplierEdit['id']??0)?>">

        <label>Supplier name
            <input name="name" required maxlength="150"
                   value="<?=e($supplierEdit['name']??'')?>">
        </label>

        <label>Email
            <input type="email" name="email" maxlength="254"
                   value="<?=e($supplierEdit['email']??'')?>">
        </label>

        <label>Phone
            <input name="phone" maxlength="30"
                   value="<?=e($supplierEdit['phone']??'')?>">
        </label>

        <label>Address
            <input name="address" maxlength="255"
                   value="<?=e($supplierEdit['address']??'')?>">
        </label>

        <button>Save supplier</button>

        <?php if($supplierEdit): ?>
            <a href="/?page=suppliers">Cancel</a>
        <?php endif; ?>

    </form>
</section>

<?php endif; ?>

<section class="panel">
    <h2>Supplier list</h2>

    <div class="scroll">
        <table>
            <tr>
                <th>Name</th>
                <th>Email</th>
                <th>Phone</th>
                <th>Address</th>

                <?php if($u['role']==='admin'): ?>
                    <th>Actions</th>
                <?php endif; ?>
            </tr>

            <?php
            $suppliers=db()->query(
                'SELECT * FROM suppliers WHERE active=1 ORDER BY name'
            )->fetchAll();
            ?>

            <?php foreach($suppliers as $r): ?>
            <tr>
                <td><?=e($r['name'])?></td>
                <td><?=e($r['email']??'')?></td>
                <td><?=e($r['phone']??'')?></td>
                <td><?=e($r['address']??'')?></td>

                <?php if($u['role']==='admin'): ?>

                <td>
                    <a href="/?page=suppliers&amp;edit_supplier=<?=e($r['id'])?>">
                        Edit
                    </a>

                    <form method="post"
                          onsubmit="return confirm('Archive this supplier?');">

                        <?php hidden('archive_supplier'); ?>

                        <input type="hidden" name="id"
                               value="<?=e($r['id'])?>">

                        <button class="secondary">Archive</button>
                    </form>
                </td>

                <?php endif; ?>
            </tr>
            <?php endforeach; ?>

            <?php if(!$suppliers): ?>
            <tr>
                <td colspan="<?=$u['role']==='admin'?5:4?>">
                    No suppliers found.
                </td>
            </tr>
            <?php endif; ?>

        </table>
    </div>
</section>


<?php elseif(in_array($page,['checkout','sales','reports'],true)): ?>
<?php require __DIR__.'/../src/sales_views.php'; ?>

<?php else:

$search=trim($_GET['q']??'');

$q=db()->prepare(
    'SELECT * FROM products WHERE active=1
     AND (name LIKE ? OR sku LIKE ? OR category LIKE ?)
     ORDER BY name'
);

$term='%'.$search.'%';
$q->execute([$term,$term,$term]);
$rows=$q->fetchAll();

$stats=db()->query(
    'SELECT COUNT(*) AS total,
     COALESCE(SUM(quantity),0) AS units,
     COALESCE(SUM(quantity<=reorder_level),0) AS low
     FROM products WHERE active=1'
)->fetch();

$edit=null;

if($u['role']==='admin' && isset($_GET['edit'])) {
    $q=db()->prepare('SELECT * FROM products WHERE id=? AND active=1');
    $q->execute([(int)$_GET['edit']]);
    $edit=$q->fetch();
}
?>

<p class="eyebrow">INVENTORY / <?=e(strtoupper($u['role']))?></p>

<h1>Product catalog</h1>

<p>Signed in as <?=e($u['email'])?></p>

<div class="stats">
    <div>
        Active products
        <strong><?=e($stats['total'])?></strong>
    </div>

    <div>
        Units in stock
        <strong><?=e($stats['units'])?></strong>
    </div>

    <div>
        Low stock
        <strong><?=e($stats['low'])?></strong>
    </div>
</div>


<?php if($u['role']==='admin'): ?>

<section class="panel">
    <h2><?=$edit?'Edit product':'Add product'?></h2>

    <form method="post" class="fields">
        <?php hidden('product'); ?>

        <input type="hidden" name="id" value="<?=e($edit['id']??0)?>">

        <label>SKU
            <input name="sku" required maxlength="64" value="<?=e($edit['sku']??'')?>">
        </label>

        <label>Name
            <input name="name" required maxlength="150" value="<?=e($edit['name']??'')?>">
        </label>

        <label>Category
            <input name="category" required maxlength="100" value="<?=e($edit['category']??'')?>">
        </label>

        <label>Price ($)
            <input name="price" type="number" min="0" step=".01" required value="<?=e($edit['price']??'')?>">
        </label>

        <label>Reorder level
            <input type="number" name="reorder" min="0" required value="<?=e($edit['reorder_level']??5)?>">
        </label>

        <button>Save product</button>
    </form>
</section>

<?php endif; ?>


<section class="panel">

    <form method="get" class="search">
        <input name="q" placeholder="Search SKU, name, category" value="<?=e($search)?>">
        <button>Search</button>
    </form>

    <div class="scroll">
        <table>
            <tr>
                <th>Product</th>
                <th>Category</th>
                <th>Price</th>
                <th>Stock</th>
                <th>Adjust stock</th>
                <th>Actions</th>
            </tr>

            <?php foreach($rows as $r): ?>

            <tr>
                <td>
                    <strong><?=e($r['name'])?></strong>
                    <small><?=e($r['sku'])?></small>
                </td>

                <td><?=e($r['category'])?></td>

                <td>$<?=e($r['price'])?></td>

                <td>
                    <?=e($r['quantity'])?>

                    <?php if($r['quantity']<=$r['reorder_level']): ?>
                        <span class="badge">Low</span>
                    <?php endif; ?>
                </td>

                <td>
                    <form method="post" class="stock">
                        <?php hidden('stock'); ?>

                        <input type="hidden" name="id" value="<?=e($r['id'])?>">

                        <input aria-label="Change in units"
                               type="number" name="delta"
                               placeholder="+ / −" required>

                        <input aria-label="Reason"
                               name="reason" placeholder="Reason"
                               required maxlength="200">

                        <button>Apply</button>
                    </form>
                </td>

                <td>
                    <?php if($u['role']==='admin'): ?>

                        <a href="/?edit=<?=e($r['id'])?>">Edit</a>

                        <?php if(!$r['quantity']): ?>

                        <form method="post">
                            <?php hidden('archive'); ?>

                            <input type="hidden" name="id"
                                   value="<?=e($r['id'])?>">

                            <button class="secondary">Archive</button>
                        </form>

                        <?php endif; ?>

                    <?php endif; ?>
                </td>
            </tr>

            <?php endforeach; ?>

            <?php if(!$rows): ?>
            <tr>
                <td colspan="6">No matching products.</td>
            </tr>
            <?php endif; ?>

        </table>
    </div>
</section>

<?php endif; ?>

</main>
</body>
</html>