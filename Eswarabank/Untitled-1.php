<?php
header("Content-Type: application/json");
require_once 'db.php';

$action = $_GET['action'] ?? '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $data = json_decode(file_get_contents("php://input"), true);

    // 1. CREATE ACCOUNT
    if ($action === 'create') {
        $bank = trim($data['bank']);
        $name = trim($data['name']);
        $password = trim($data['password']); // நிஜ பயன்பாட்டில் password_hash பயன்படுத்தவும்
        $deposit = floatval($data['deposit']);

        try {
            $pdo->beginTransaction();

            // கணக்கைச் செருகுதல்
            $stmt = $pdo->prepare("INSERT INTO accounts (bank, name, password, deposit) VALUES (?, ?, ?, ?)");
            $stmt->execute([$bank, $name, $password, $deposit]);
            $accountId = $pdo->lastInsertId();

            // முதல் டெபாசிட் லெட்ஜர் பதிவு
            $stmtTx = $pdo->prepare("INSERT INTO transactions (account_id, type, amount) VALUES (?, 'Amount Credited', ?)");
            $stmtTx->execute([$accountId, $deposit]);

            $pdo->commit();
            echo json_encode(["status" => "success", "message" => "Account Added Successfully!"]);
        } catch (Exception $e) {
            $pdo->rollBack();
            echo json_encode(["status" => "error", "message" => "Account already exists or DB error."]);
        }
    }

    // 2. AUTHENTICATE / LOGIN
    if ($action === 'login') {
        $name = trim($data['name']);
        $password = trim($data['password']);

        $stmt = $pdo->prepare("SELECT * FROM accounts WHERE LOWER(name) = LOWER(?) AND password = ?");
        $stmt->execute([$name, $password]);
        $account = $stmt->fetch(PDO::FETCH_ASSOC);

        if ($account) {
            // லெட்ஜர் விபரங்களைப் பெறுதல்
            $stmtTx = $pdo->prepare("SELECT type, amount, DATE_FORMAT(date, '%r') as date FROM transactions WHERE account_id = ? ORDER BY id DESC");
            $stmtTx->execute([$account['id']]);
            $ledger = $stmtTx->fetchAll(PDO::FETCH_ASSOC);

            echo json_encode([
                "status" => "success",
                "account" => [
                    "id" => $account['id'],
                    "bank" => $account['bank'],
                    "name" => $account['name'],
                    "deposit" => floatval($account['deposit']),
                    "ledger" => $ledger
                ]
            ]);
        } else {
            echo json_encode(["status" => "error", "message" => "Account not found or invalid PIN."]);
        }
    }

    // 3. TRANSACTION (DEPOSIT / WITHDRAWAL)
    if ($action === 'transaction') {
        $accountId = intval($data['account_id']);
        $type = $data['type']; // 'deposit' or 'withdraw'
        $amount = floatval($data['amount']);

        try {
            $pdo->beginTransaction();

            // தற்போதைய பேலன்ஸ் சரிபார்ப்பு
            $stmt = $pdo->prepare("SELECT deposit FROM accounts WHERE id = ? FOR UPDATE");
            $stmt->execute([$accountId]);
            $currentDeposit = floatval($stmt->fetchColumn());

            if ($type === 'withdraw' && $currentDeposit < $amount) {
                throw new Exception("Insufficient funds.");
            }

            $newBalance = ($type === 'deposit') ? ($currentDeposit + $amount) : ($currentDeposit - $amount);
            $txType = ($type === 'deposit') ? 'Amount Credited' : 'Amount Debited';

            // பேலன்ஸ் அப்டேட்
            $updateStmt = $pdo->prepare("UPDATE accounts SET deposit = ? WHERE id = ?");
            $updateStmt->execute([$newBalance, $accountId]);

            // லெட்ஜர் என்ட்ரி
            $txStmt = $pdo->prepare("INSERT INTO transactions (account_id, type, amount) VALUES (?, ?, ?)");
            $txStmt->execute([$accountId, $txType, $amount]);

            $pdo->commit();
            echo json_encode(["status" => "success", "message" => "Transaction Completed!"]);
        } catch (Exception $e) {
            $pdo->rollBack();
            echo json_encode(["status" => "error", "message" => $e->getmessage()]);
        }
    }
}

// 4. GET ALL ACCOUNTS (For Sidebar)
if ($_SERVER['REQUEST_METHOD'] === 'GET' && $action === 'list') {
    $stmt = $pdo->query("SELECT bank, name, deposit FROM accounts ORDER BY id DESC");
    $accounts = $stmt->fetchAll(PDO::FETCH_ASSOC);
    echo json_encode($accounts);
}
?>