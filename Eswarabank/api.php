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
        $password = trim($data['password']);
        $deposit = floatval($data['deposit']);

        if (!preg_match("/^[a-zA-Z\s]+$/", $name)) {
            echo json_encode(["status" => "error", "message" => "Account Name can only contain letters."]);
            exit;
        }

        if (!preg_match("/^\d{4}$/", $password)) {
            echo json_encode(["status" => "error", "message" => "Password must be exactly 4 numbers."]);
            exit;
        }

        try {
            $pdo->beginTransaction();

            $stmt = $pdo->prepare("INSERT INTO accounts (bank, name, password, deposit) VALUES (?, ?, ?, ?)");
            $stmt->execute([$bank, $name, $password, $deposit]);
            $accountId = $pdo->lastInsertId();

            $stmtTx = $pdo->prepare("INSERT INTO transactions (account_id, type, amount) VALUES (?, 'Amount Credited', ?)");
            $stmtTx->execute([$accountId, $deposit]);

            $pdo->commit();
            echo json_encode(["status" => "success", "message" => "Account Added Successfully!"]);
        } catch (Exception $e) {
            $pdo->rollBack();
            echo json_encode(["status" => "error", "message" => "Error: Account name already exists."]);
        }
    }

    // 2. AUTHENTICATE / CHECK ACCOUNT
    if ($action === 'login') {
        $name = trim($data['name']);
        $password = trim($data['password']);

        $stmt = $pdo->prepare("SELECT * FROM accounts WHERE LOWER(name) = LOWER(?) AND password = ?");
        $stmt->execute([$name, $password]);
        $account = $stmt->fetch(PDO::FETCH_ASSOC);

        if ($account) {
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
            echo json_encode(["status" => "error", "message" => "Invalid Name or 4-Digit PIN."]);
        }
    }

    // 3. EXECUTE TRANSACTIONS (DEPOSIT / WITHDRAW)
    if ($action === 'transaction') {
        $accountId = intval($data['account_id']);
        $type = $data['type']; 
        $amount = floatval($data['amount']);

        try {
            $pdo->beginTransaction();

            $stmt = $pdo->prepare("SELECT deposit FROM accounts WHERE id = ? FOR UPDATE");
            $stmt->execute([$accountId]);
            $currentDeposit = floatval($stmt->fetchColumn());

            if ($type === 'withdraw' && $currentDeposit < $amount) {
                throw new Exception("Transaction Failed: Insufficient funds available.");
            }

            $newBalance = ($type === 'deposit') ? ($currentDeposit + $amount) : ($currentDeposit - $amount);
            $txType = ($type === 'deposit') ? 'Amount Credited' : 'Amount Debited';

            $updateStmt = $pdo->prepare("UPDATE accounts SET deposit = ? WHERE id = ?");
            $updateStmt->execute([$newBalance, $accountId]);

            $txStmt = $pdo->prepare("INSERT INTO transactions (account_id, type, amount) VALUES (?, ?, ?)");
            $txStmt->execute([$accountId, $txType, $amount]);

            $pdo->commit();
            echo json_encode(["status" => "success", "message" => "Amount is " . ($type === 'deposit' ? 'Credited.' : 'Debited.')]);
        } catch (Exception $e) {
            $pdo->rollBack();
            echo json_encode(["status" => "error", "message" => $e->getMessage()]);
        }
    }

    // 4. FUND TRANSFER BETWEEN ACCOUNTS
    if ($action === 'transfer') {
        $senderName = trim($data['sender']);
        $pin = trim($data['pin']);
        $receiverName = trim($data['receiver']);
        $amount = floatval($data['amount']);

        try {
            $pdo->beginTransaction();

            $stmtSender = $pdo->prepare("SELECT id, deposit FROM accounts WHERE LOWER(name) = LOWER(?) AND password = ? FOR UPDATE");
            $stmtSender->execute([$senderName, $pin]);
            $sender = $stmtSender->fetch(PDO::FETCH_ASSOC);

            if (!$sender) {
                throw new Exception("Transfer Failed: Invalid Sender name or PIN.");
            }

            if (floatval($sender['deposit']) < $amount) {
                throw new Exception("Transfer Failed: Insufficient balance.");
            }

            $stmtRec = $pdo->prepare("SELECT id, deposit FROM accounts WHERE LOWER(name) = LOWER(?) FOR UPDATE");
            $stmtRec->execute([$receiverName]);
            $receiver = $stmtRec->fetch(PDO::FETCH_ASSOC);

            if (!$receiver) {
                throw new Exception("Transfer Failed: Receiver account not found.");
            }

            $newSenderBalance = floatval($sender['deposit']) - $amount;
            $upSender = $pdo->prepare("UPDATE accounts SET deposit = ? WHERE id = ?");
            $upSender->execute([$newSenderBalance, $sender['id']]);

            $newRecBalance = floatval($receiver['deposit']) + $amount;
            $upRec = $pdo->prepare("UPDATE accounts SET deposit = ? WHERE id = ?");
            $upRec->execute([$newRecBalance, $receiver['id']]);

            $txSender = $pdo->prepare("INSERT INTO transactions (account_id, type, amount) VALUES (?, ?, ?)");
            $txSender->execute([$sender['id'], "Sent to " . $receiverName, $amount]);

            $txRec = $pdo->prepare("INSERT INTO transactions (account_id, type, amount) VALUES (?, ?, ?)");
            $txRec->execute([$receiver['id'], "Received from " . $senderName, $amount]);

            $pdo->commit();
            echo json_encode(["status" => "success", "message" => "Fund Transfer Successful!"]);
        } catch (Exception $e) {
            $pdo->rollBack();
            echo json_encode(["status" => "error", "message" => $e->getMessage()]);
        }
    }
}
?>