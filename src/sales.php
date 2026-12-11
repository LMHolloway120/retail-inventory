<?php
declare(strict_types=1);

// All money arithmetic uses integer cents. Stored prices are read from MySQL, never the browser.
function money_cents(string $amount): int {
    if (!preg_match('/^\d{1,12}(?:\.\d{1,2})?$/D', $amount)) throw new InvalidArgumentException('Invalid monetary amount.');
    [$whole,$fraction]=array_pad(explode('.', $amount, 2),2,'');
    return (int)$whole*100+(int)str_pad($fraction,2,'0');
}
function cents_decimal(int $cents): string {
    return intdiv($cents,100).'.'.str_pad((string)($cents%100),2,'0',STR_PAD_LEFT);
}
function cart_quantities(mixed $input): array {
    if (!is_array($input)) throw new InvalidArgumentException('Choose up to 100 products.');
    $cart=[];
    foreach ($input as $id=>$raw) {
        if (!is_scalar($raw)) throw new InvalidArgumentException('Invalid quantity.');
        if ($raw==='' || $raw==='0' || $raw===0) continue;
        $pid=filter_var($id,FILTER_VALIDATE_INT);
        $qty=filter_var($raw,FILTER_VALIDATE_INT);
        if ($pid===false || $pid<1 || $qty===false || $qty<1 || $qty>1000000) throw new InvalidArgumentException('Quantities must be whole numbers from 1 to 1,000,000.');
        $cart[$pid]=$qty;
    }
    if (!$cart) throw new InvalidArgumentException('Select at least one product.');
    if (count($cart)>100) throw new InvalidArgumentException('Choose up to 100 products.');
    ksort($cart,SORT_NUMERIC); // Stable lock order reduces deadlock risk.
    return $cart;
}
function complete_sale(PDO $pdo,int $uid,array $cart,string $key): int {
    if (!preg_match('/^[a-f0-9]{64}$/D',$key)) throw new InvalidArgumentException('Reload checkout before submitting.');
    $cart=cart_quantities($cart);
    $pdo->beginTransaction();
    try {
        // Inserting the unique key first serializes retries of the same checkout request.
        $pdo->prepare('INSERT INTO sales(user_id,request_key,total) VALUES(?,?,0.00)')->execute([$uid,$key]);
        $saleId=(int)$pdo->lastInsertId(); $total=0;
        foreach($cart as $id=>$qty) {
            $q=$pdo->prepare('SELECT id,sku,name,price,quantity FROM products WHERE id=? AND active=1 FOR UPDATE');
            $q->execute([$id]); $p=$q->fetch();
            if (!$p || (int)$p['quantity']<$qty) throw new InvalidArgumentException('Insufficient stock or unavailable product. Refresh checkout and check quantities.');
            $line=money_cents((string)$p['price'])*$qty;
            $total+=$line;
            if ($total>99999999999999) throw new InvalidArgumentException('Sale total exceeds the supported limit.');
            $pdo->prepare('INSERT INTO sale_items(sale_id,product_id,sku,product_name,quantity,unit_price,line_total) VALUES(?,?,?,?,?,?,?)')->execute([$saleId,$id,$p['sku'],$p['name'],$qty,$p['price'],cents_decimal($line)]);
            $pdo->prepare('UPDATE products SET quantity=quantity-? WHERE id=?')->execute([$qty,$id]);
            $pdo->prepare('INSERT INTO stock_movements(product_id,user_id,delta,reason) VALUES(?,?,?,?)')->execute([$id,$uid,-$qty,'Sale #'.$saleId]);
        }
        $pdo->prepare('UPDATE sales SET total=? WHERE id=?')->execute([cents_decimal($total),$saleId]);
        $pdo->commit(); return $saleId;
    } catch(Throwable $ex) {
        if($pdo->inTransaction()) $pdo->rollBack();
        if($ex instanceof PDOException && ($ex->errorInfo[1]??0)===1062) {
            $q=$pdo->prepare('SELECT id FROM sales WHERE request_key=? AND user_id=?');
            $q->execute([$key,$uid]); $existing=$q->fetchColumn();
            if($existing!==false) return (int)$existing;
        }
        throw $ex;
    }
}
function report_dates(mixed $from,mixed $to): array {
    if(!is_string($from)||!is_string($to)) throw new InvalidArgumentException('Invalid dates.');
    $a=DateTimeImmutable::createFromFormat('!Y-m-d',$from); $b=DateTimeImmutable::createFromFormat('!Y-m-d',$to);
    if(!$a||!$b||$a->format('Y-m-d')!==$from||$b->format('Y-m-d')!==$to||$a>$b||$a->diff($b)->days>366) throw new InvalidArgumentException('Choose a valid date range of up to 367 days.');
    return [$from,$to,$b->modify('+1 day')->format('Y-m-d')];
}
function report_data(PDO $pdo,string $from,string $until): array {
    // A consistent snapshot prevents concurrent checkout from producing conflicting report totals.
    $pdo->beginTransaction();
    try {
        $q=$pdo->prepare('SELECT COUNT(*) transactions,COALESCE(SUM(total),0) revenue FROM sales WHERE created_at>=? AND created_at<?'); $q->execute([$from,$until]); $summary=$q->fetch();
        $q=$pdo->prepare('SELECT DATE(created_at) day,SUM(total) revenue FROM sales WHERE created_at>=? AND created_at<? GROUP BY DATE(created_at) ORDER BY day'); $q->execute([$from,$until]); $daily=$q->fetchAll();
        $q=$pdo->prepare('SELECT i.product_id,MAX(i.product_name) name,SUM(i.quantity) units,SUM(i.line_total) revenue FROM sale_items i JOIN sales s ON s.id=i.sale_id WHERE s.created_at>=? AND s.created_at<? GROUP BY i.product_id ORDER BY units DESC,i.product_id LIMIT 10'); $q->execute([$from,$until]); $top=$q->fetchAll();
        $low=$pdo->query('SELECT sku,name,quantity,reorder_level FROM products WHERE active=1 AND quantity<=reorder_level ORDER BY quantity,sku')->fetchAll();
        $pdo->commit(); return compact('summary','daily','top','low');
    } catch(Throwable $ex) { if($pdo->inTransaction()) $pdo->rollBack(); throw $ex; }
}
