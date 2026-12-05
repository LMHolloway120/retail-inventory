<?php
// Included after authentication by public/index.php; never exposed as a web endpoint.
if(!isset($u) || !$u) { http_response_code(403); exit; }
if($page==='checkout'):
    $key=bin2hex(random_bytes(32));
    $_SESSION['checkout_keys']??=[];
    $_SESSION['checkout_keys'][$key]=time();
    $_SESSION['checkout_keys']=array_slice($_SESSION['checkout_keys'],-20,null,true);
    $products=db()->query('SELECT id,sku,name,price,quantity FROM products WHERE active=1 AND quantity>0 ORDER BY name')->fetchAll();
?>
<p class="eyebrow">SALES / CHECKOUT</p><h1>Record a sale</h1>
<p>Enter quantities for the products being purchased. Prices and availability are verified when the sale is saved. This demo records sales without processing payments. Amounts are before tax; discounts and refunds are outside this version.</p>
<section class="panel"><form method="post"><?php hidden('checkout'); ?><input type="hidden" name="request_key" value="<?=e($key)?>">
<div class="scroll"><table><thead><tr><th>Product</th><th>Unit price</th><th>Available</th><th>Quantity to sell</th></tr></thead><tbody>
<?php foreach($products as $p): ?><tr><td><strong><?=e($p['name'])?></strong><small><?=e($p['sku'])?></small></td><td>$<?=e($p['price'])?></td><td><?=e($p['quantity'])?></td><td><input aria-label="Quantity for <?=e($p['name'])?>" type="number" min="0" max="<?=e(min(1000000,(int)$p['quantity']))?>" step="1" name="quantities[<?=e($p['id'])?>]" value="0" data-price="<?=e($p['price'])?>" class="sale-quantity"></td></tr><?php endforeach; ?>
<?php if(!$products): ?><tr><td colspan="4">No products in stock. Add stock in the catalog first.</td></tr><?php endif; ?></tbody></table></div>
<p class="checkout-total">Estimated total: <output id="checkout-total" aria-live="polite">$0.00</output></p>
<button <?=!$products?'disabled':''?>>Complete sale</button></form></section>
<script src="/checkout.js" defer></script>
<?php elseif($page==='sales'):
    $params=[]; $where='';
    if($u['role']!=='admin') { $where=' WHERE s.user_id=?'; $params[]=$u['id']; }
    $q=db()->prepare('SELECT s.id,s.total,s.created_at,u.email FROM sales s JOIN users u ON u.id=s.user_id'.$where.' ORDER BY s.id DESC LIMIT 100'); $q->execute($params); $sales=$q->fetchAll();
?>
<p class="eyebrow">SALES / HISTORY</p><h1>Sales history</h1><p>Latest 100 sales. Staff see their own sales; administrators see all sales.</p>
<?php if(isset($_GET['sale'])):
    $id=filter_var($_GET['sale'],FILTER_VALIDATE_INT);
    $q=db()->prepare('SELECT * FROM sales WHERE id=?'.($u['role']!=='admin'?' AND user_id=?':''));
    $q->execute($u['role']==='admin'?[$id]:[$id,$u['id']]); $receipt=$q->fetch();
    if($receipt): $q=db()->prepare('SELECT * FROM sale_items WHERE sale_id=? ORDER BY id'); $q->execute([$id]); ?>
<section class="panel"><h2>Receipt #<?=e($id)?></h2><p><?=e($receipt['created_at'])?> · USD · Before tax</p><div class="scroll"><table><tr><th>Product</th><th>Quantity</th><th>Unit price</th><th>Line total</th></tr><?php foreach($q as $item): ?><tr><td><?=e($item['product_name'])?><small><?=e($item['sku'])?></small></td><td><?=e($item['quantity'])?></td><td>$<?=e($item['unit_price'])?></td><td>$<?=e($item['line_total'])?></td></tr><?php endforeach; ?></table></div><h2>Total: $<?=e($receipt['total'])?></h2></section>
<?php else: ?><p class="error">Receipt unavailable.</p><?php endif; endif; ?>
<section class="panel scroll"><table><thead><tr><th>Sale</th><th>Date</th><th>Cashier</th><th>Total</th></tr></thead><tbody><?php foreach($sales as $s): ?><tr><td><a href="/?page=sales&amp;sale=<?=e($s['id'])?>">#<?=e($s['id'])?></a></td><td><?=e($s['created_at'])?></td><td><?=e($s['email'])?></td><td>$<?=e($s['total'])?></td></tr><?php endforeach; ?><?php if(!$sales): ?><tr><td colspan="4">No recorded sales yet.</td></tr><?php endif; ?></tbody></table></section>
<?php elseif($page==='reports'):
    require_admin($u);
    try {
        [$from,$to,$until]=report_dates($_GET['from']??date('Y-m-d',strtotime('-29 days')),$_GET['to']??date('Y-m-d'));
        $data=report_data(db(),$from,$until);
    } catch(InvalidArgumentException $ex) { echo '<p class="error">'.e($ex->getMessage()).'</p><a href="/?page=reports">Reset dates</a>'; return; }
    $daily=array_column($data['daily'],'revenue','day'); $days=[];
    for($d=new DateTimeImmutable($from);$d->format('Y-m-d')<$until;$d=$d->modify('+1 day')) $days[$d->format('Y-m-d')]=$daily[$d->format('Y-m-d')]??'0.00';
    $max=max(1,...array_map('money_cents',array_values($days)));
    $topMax = $data['top'] ? max(1, (int)$data['top'][0]['units']) : 1;
?>
<p class="eyebrow">MANAGEMENT / DASHBOARD</p><h1>Dashboard &amp; reports</h1><p>Sales use the database session time zone. Low stock shows current inventory, independent of the selected sales dates.</p>
<section class="panel"><form method="get" class="fields"><input type="hidden" name="page" value="reports"><label>From<input type="date" name="from" value="<?=e($from)?>" required></label><label>Through<input type="date" name="to" value="<?=e($to)?>" required></label><button>Apply dates</button></form></section>
<div class="stats"><div>Sales revenue · USD<strong>$<?=e($data['summary']['revenue'])?></strong></div><div>Completed sales<strong><?=e($data['summary']['transactions'])?></strong></div><div>Low-stock products · now<strong><?=count($data['low'])?></strong></div></div>
<section class="panel"><h2>Daily sales revenue</h2><p><?=e($from)?> through <?=e($to)?> · USD, before tax</p>
<?php if(!(int)$data['summary']['transactions']): ?><p>No sales in this date range.</p><?php endif; ?>
<div class="chart-scroll"><svg viewBox="0 0 900 220" role="img" aria-label="Daily sales revenue chart. Exact values are in the table below."><line x1="25" y1="190" x2="880" y2="190" stroke="#b9c9c1"/>
<?php $points=[]; $i=0; $count=count($days); foreach($days as $day=>$value) { $x=25+($count===1?425:$i*850/($count-1)); $y=190-money_cents((string)$value)*165/$max; $points[]=round($x,2).','.round($y,2); $i++; } ?>
<polyline points="<?=e(implode(' ',$points))?>" fill="none" stroke="#17654f" stroke-width="3"/>
<?php $i=0; foreach($days as $day=>$value): $x=25+($count===1?425:$i*850/($count-1)); $y=190-money_cents((string)$value)*165/$max; $i++; ?><circle cx="<?=e(round($x,2))?>" cy="<?=e(round($y,2))?>" r="3" fill="#17654f"><title><?=e($day.' $'.$value)?></title></circle><?php endforeach; ?>
<text x="25" y="212" font-size="12"><?=e($from)?></text><text x="790" y="212" font-size="12"><?=e($to)?></text><text x="25" y="16" font-size="12">Peak scale: $<?=e(cents_decimal($max))?></text></svg></div>
<details><summary>View daily chart data</summary><table><tr><th>Date</th><th>Revenue</th></tr><?php foreach($days as $day=>$value): ?><tr><td><?=e($day)?></td><td>$<?=e($value)?></td></tr><?php endforeach; ?></table></details></section>
<section class="panel"><h2>Top 10 products by units sold</h2><p>Historical sales include products that have since been archived. Names reflect saved sale records.</p>
<?php foreach($data['top'] as $p): ?><div class="rank-row"><strong><?=e($p['name'])?></strong><meter min="0" max="<?=e($topMax)?>" value="<?=e($p['units'])?>" aria-label="<?=e($p['name'].' units sold')?>"></meter><span><?=e($p['units'])?> units · $<?=e($p['revenue'])?></span></div><?php endforeach; ?><?php if(!$data['top']): ?><p>No products sold in this date range.</p><?php endif; ?></section>
<section class="panel scroll"><h2>Low stock · current inventory</h2><table><tr><th>SKU</th><th>Product</th><th>Available</th><th>Reorder level</th></tr><?php foreach($data['low'] as $p): ?><tr><td><?=e($p['sku'])?></td><td><?=e($p['name'])?></td><td><?=e($p['quantity'])?></td><td><?=e($p['reorder_level'])?></td></tr><?php endforeach; ?><?php if(!$data['low']): ?><tr><td colspan="4">All active products are above their reorder levels.</td></tr><?php endif; ?></table></section>
<?php endif; ?>
