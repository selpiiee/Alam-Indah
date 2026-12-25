<?php
require __DIR__ . '/includes/bootstrap.php'; require_can('items.delete');
if (!is_post()) redirect('items.php'); csrf_check();
$id = (int)($_POST['id'] ?? 0); $it = row("SELECT name FROM items WHERE id=? AND branch_id=?", [$id, bid()]);
if (!$it) { flash('Barang tidak ditemukan.', 'err'); redirect('items.php'); }
$pdo = db(); $pdo->beginTransaction();
try {
    $txns = array_column(rows("SELECT DISTINCT transaction_id FROM stock_transaction_items WHERE item_id=?", [$id]), 'transaction_id');
    q("DELETE FROM stock_transaction_items WHERE item_id=?", [$id]);
    foreach ($txns as $t) if (!val("SELECT COUNT(*) FROM stock_transaction_items WHERE transaction_id=?", [$t])) q("DELETE FROM stock_transactions WHERE id=?", [$t]);
    q("DELETE FROM items WHERE id=?", [$id]); $pdo->commit();
    flash('Barang “' . e($it['name']) . '” berhasil dihapus.');
} catch (Throwable $ex) { $pdo->rollBack(); flash('Barang tidak dapat dihapus: ' . e($ex->getMessage()), 'err'); }
redirect('items.php');
