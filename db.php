<?php 

$host = '127.0.0.1';
$dbname = 'jbudget';
$dbusername = 'user';
$dbpassword = '';

try{
    $pdo = new PDO("mysql:host=$host;dbname=$dbname", $dbusername, $dbpassword);
    $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);

    /* Lightweight schema bootstrap for existing installations. The db.sql
       dump is also updated below for fresh installs. */
    $pdo->exec("CREATE TABLE IF NOT EXISTS wallets (
        id INT(11) NOT NULL AUTO_INCREMENT,
        user_id INT(11) NOT NULL,
        name VARCHAR(50) NOT NULL,
        balance INT(11) NOT NULL DEFAULT 0,
        PRIMARY KEY (id),
        UNIQUE KEY wallets_user_name (user_id, name)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

    $pdo->exec("ALTER TABLE transactions
        ADD COLUMN IF NOT EXISTS wallet_id INT(11) DEFAULT NULL,
        ADD COLUMN IF NOT EXISTS transfer_wallet_id INT(11) DEFAULT NULL");

    $pdo->exec("ALTER TABLE users
        ADD COLUMN IF NOT EXISTS excluded_categories VARCHAR(1000) NOT NULL DEFAULT '[]'");

    $pdo->exec("INSERT INTO wallets (user_id, name, balance)
        SELECT u.id, 'Actual Wallet', u.balance
        FROM users u
        WHERE NOT EXISTS (
            SELECT 1 FROM wallets w WHERE w.user_id = u.id
        )");

    $pdo->exec("UPDATE transactions t
        JOIN wallets w ON w.user_id = 1
        SET t.wallet_id = w.id
        WHERE t.wallet_id IS NULL
          AND w.id = (
              SELECT id FROM wallets WHERE user_id = 1
              ORDER BY id ASC LIMIT 1
          )");

}catch(PDOException $e){
    die("Connection failed: " . $e->getMessage());
}


?>