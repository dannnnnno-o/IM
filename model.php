<?php 
const APP_BASE_PATH = "/im";

function app_url(string $path = ""){
    return APP_BASE_PATH . "/" . ltrim($path, "/");
}

const PREDEFINED_CATEGORIES = [
    "Food",
    "Groceries",
    "Transport",
    "Bills",
    "Salary",
    "Entertainment",
    "Health",
    "Other",
    "Goal Investment",
];

/* Fixed category for invest/take-back rows written by goals.php.
    Also part of PREDEFINED_CATEGORIES so History/Summary label it naturally. */
const GOAL_CATEGORY = "Goal Investment";

/* ---- Category types (Sprint 14, 29 Oct 2026) ------------------------------- */

/* Transaction modes a category may serve: "expense", "income" or "both". */
const CATEGORY_EXPENSE = "expense";
const CATEGORY_INCOME = "income";
const CATEGORY_BOTH = "both";

/* Every predefined category that can be picked on the Make Transaction
    form, with the modes it allows. Goal Investment is deliberately ABSENT —
    it is the system-written label for goal invest/take-back rows and is not
    a spending habit; History/Summary still label it via the name lists. */
const PREDEFINED_PICKABLE_CATEGORIES = [
    "Food" => CATEGORY_EXPENSE,
    "Groceries" => CATEGORY_EXPENSE,
    "Transport" => CATEGORY_EXPENSE,
    "Bills" => CATEGORY_EXPENSE,
    "Salary" => CATEGORY_INCOME,
    "Entertainment" => CATEGORY_EXPENSE,
    "Health" => CATEGORY_EXPENSE,
    "Other" => CATEGORY_BOTH,
];

const MAX_CUSTOM_CATEGORIES = 20;
const MAX_CATEGORY_NAME_LENGTH = 30;

/* Name cap for the landing page's name prompt (index.php). Matches the
   users.username column width (varchar(50)); enforced before save_username(). */
const MAX_USERNAME_LENGTH = 50;

/* Signed-INT ceiling for the money columns (users.balance, transactions.amount,
   goals.target_amount/investment are all int(11)). Guards the cached-balance
   UPDATE against SQLSTATE 22003 "out of range". */
const MAX_AMOUNT = 2147483647;

function parse_amount_expression(string $input): ?int{
    if(strlen($input) > 255){
        return null;
    }

    $tokens = [];
    $offset = 0;
    while($offset < strlen($input)){
        if(!preg_match('/\G\s*(\d+|[()+*-])\s*/', $input, $match, 0, $offset)){
            return null;
        }
        $tokens[] = $match[1];
        $offset += strlen($match[0]);
    }

    if($tokens === []){
        return null;
    }

    $index = 0;
    $parseExpression = null;
    $parseTerm = null;
    $parseFactor = null;

    $parseFactor = function() use (&$tokens, &$index, &$parseExpression, &$parseFactor): ?int{
        $token = $tokens[$index] ?? null;

        if($token === "+" || $token === "-"){
            $index++;
            $value = $parseFactor();
            if($value === null || ($token === "-" && $value === PHP_INT_MIN)){
                return null;
            }
            return $token === "-" ? -$value : $value;
        }

        if($token === "("){
            $index++;
            $value = $parseExpression();
            if($value === null || ($tokens[$index] ?? null) !== ")"){
                return null;
            }
            $index++;
            return $value;
        }

        if($token === null || !ctype_digit($token)){
            return null;
        }

        $digits = ltrim($token, "0");
        $digits = $digits === "" ? "0" : $digits;
        $maxInteger = (string) PHP_INT_MAX;
        if(strlen($digits) > strlen($maxInteger)
            || (strlen($digits) === strlen($maxInteger) && strcmp($digits, $maxInteger) > 0)){
            return null;
        }

        $index++;
        return (int) $digits;
    };

    $parseTerm = function() use (&$tokens, &$index, &$parseFactor): ?int{
        $value = $parseFactor();
        if($value === null){
            return null;
        }

        while(($tokens[$index] ?? null) === "*"){
            $index++;
            $right = $parseFactor();
            if($right === null){
                return null;
            }
            $product = $value * $right;
            if(!is_int($product)){
                return null;
            }
            $value = $product;
        }
        return $value;
    };

    $parseExpression = function() use (&$tokens, &$index, &$parseTerm): ?int{
        $value = $parseTerm();
        if($value === null){
            return null;
        }

        while(($tokens[$index] ?? null) === "+" || ($tokens[$index] ?? null) === "-"){
            $operator = $tokens[$index++];
            $right = $parseTerm();
            if($right === null){
                return null;
            }

            if($operator === "+"){
                if($right > 0 && $value > PHP_INT_MAX - $right){
                    return null;
                }
                if($right < 0 && $value < PHP_INT_MIN - $right){
                    return null;
                }
                $value += $right;
            }
            else{
                if($right < 0 && $value > PHP_INT_MAX + $right){
                    return null;
                }
                if($right > 0 && $value < PHP_INT_MIN + $right){
                    return null;
                }
                $value -= $right;
            }
        }
        return $value;
    };

    $value = $parseExpression();
    return $value !== null && $index === count($tokens) ? $value : null;
}

/* Custom categories live in users.categories as a JSON array. Since Sprint
   14 each entry is an object {"name":…, "type":…}; legacy entries are
   plain strings and read as "both" (migration tolerance — the blob is only
   rewritten canonically by save_custom_category). */
function get_custom_category_rows(object $pdo, int $userId){
    $sql = "SELECT categories FROM users WHERE id = :id; ";

    $statement = $pdo -> prepare($sql);
    $statement -> bindParam(":id", $userId, PDO::PARAM_INT);
    $statement -> execute();

    $row = $statement -> fetch(PDO::FETCH_ASSOC);
    $raw = (string) ($row["categories"] ?? "");

    if($raw === ""){
        return [];
    }

    $decoded = json_decode($raw, true);
    if(!is_array($decoded)){
        return [];
    }

    $validTypes = [CATEGORY_EXPENSE, CATEGORY_INCOME, CATEGORY_BOTH];
    $rows = [];

    foreach($decoded as $entry){
        if(is_string($entry)){
            $legacyName = trim($entry);
            if($legacyName !== ""){
                $rows[] = ["name" => $legacyName, "type" => CATEGORY_BOTH];
            }
            continue;
        }

        if(!is_array($entry)){
            continue;
        }

        $name = trim((string) ($entry["name"] ?? ""));
        if($name === ""){
            continue;
        }

        $type = (string) ($entry["type"] ?? CATEGORY_BOTH);
        if(!in_array($type, $validTypes, true)){
            $type = CATEGORY_BOTH;
        }

        $rows[] = ["name" => $name, "type" => $type];
    }

    return $rows;
}

/* Name-only view (Settings preview, duplicate checks, the add-category
   AJAX contract) over the shaped rows. */
function get_custom_categories(object $pdo, int $userId){
    return array_map(function(array $row){
        return $row["name"];
    }, get_custom_category_rows($pdo, $userId));
}

/* Predefined-type deviations live in users.category_overrides as JSON
   {"Food":"income"} — only entries that actually deviate from the const
   map. Invalid values are ignored at read time; written exclusively by
   save_category_types(). */
function get_category_overrides(object $pdo, int $userId){
    $sql = "SELECT category_overrides FROM users WHERE id = :id; ";

    $statement = $pdo -> prepare($sql);
    $statement -> bindParam(":id", $userId, PDO::PARAM_INT);
    $statement -> execute();

    $row = $statement -> fetch(PDO::FETCH_ASSOC);
    $raw = (string) ($row["category_overrides"] ?? "{}");

    $decoded = json_decode($raw, true);
    if(!is_array($decoded)){
        return [];
    }

    $clean = [];
    foreach($decoded as $name => $type){
        if(is_string($name)
           && in_array($type, [CATEGORY_EXPENSE, CATEGORY_INCOME, CATEGORY_BOTH], true)){
            $clean[$name] = $type;
        }
    }
    return $clean;
}

/* Built-in pickable categories hidden from future transactions. Stored as
   a JSON list of canonical names in users.excluded_categories; unknown
   names are ignored on read. */
function get_excluded_categories(object $pdo, int $userId){
    $sql = "SELECT excluded_categories FROM users WHERE id = :id; ";

    $statement = $pdo -> prepare($sql);
    $statement -> bindParam(":id", $userId, PDO::PARAM_INT);
    $statement -> execute();

    $row = $statement -> fetch(PDO::FETCH_ASSOC);
    $raw = (string) ($row["excluded_categories"] ?? "[]");
    $decoded = json_decode($raw, true);
    if(!is_array($decoded)){
        return [];
    }

    $excluded = [];
    foreach(PREDEFINED_PICKABLE_CATEGORIES as $name => $type){
        foreach($decoded as $value){
            if(is_string($value) && mb_strtolower($value) === mb_strtolower($name)){
                $excluded[] = $name;
                break;
            }
        }
    }

    return array_values(array_unique($excluded));
}

/* Every category pickable on Make Transaction with its allowed modes:
   const map, then per-user predefined overrides, then custom rows.
   Goal Investment is not in the map by design (not pickable); customs
   override on exact case — duplicates are impossible because
   save_custom_category rejects case-insensitive collisions.
   $includeExcluded is for the management screen so hidden built-ins can
   still be listed with their type state. */
function category_type_map(object $pdo, int $userId, bool $includeExcluded = false){
    $map = PREDEFINED_PICKABLE_CATEGORIES;

    foreach(get_category_overrides($pdo, $userId) as $name => $type){
        foreach($map as $known => $knownType){
            if(mb_strtolower($known) === mb_strtolower($name)){
                $map[$known] = $type;
                break;
            }
        }
    }

    foreach(get_custom_category_rows($pdo, $userId) as $row){
        $map[$row["name"]] = $row["type"];
    }

    if(!$includeExcluded){
        foreach(get_excluded_categories($pdo, $userId) as $name){
            unset($map[$name]);
        }
    }

    return $map;
}

function all_categories(object $pdo, int $userId){
    return array_values(array_merge(PREDEFINED_CATEGORIES, get_custom_categories($pdo, $userId)));
}

function category_is_known(object $pdo, int $userId, string $category){
    $category = trim($category);
    if($category === "" || mb_strlen($category) > MAX_CATEGORY_NAME_LENGTH){
        return false;
    }

    $known = all_categories($pdo, $userId);
    foreach($known as $name){
        if(mb_strtolower($name) === mb_strtolower($category)){
            return true;
        }
    }
    return false;
}

/* Sprint 14: type-aware Make Transaction validation — replaces the old
   existence-only check at the route. Returns null when the pair is usable,
   otherwise the banner message: "Choose a valid category." for unknown
   names (Goal Investment included — it is not in the pickable map), or the
   clearer mode-mismatch line. $modeSign is "+" (income) or "-" (expense);
   the POST re-check is the enforcement, the picker filter is just UX. */
function category_mode_error(object $pdo, int $userId, string $category, string $modeSign){
    $category = trim($category);

    $matchType = null;
    $label = $category;
    foreach(category_type_map($pdo, $userId) as $name => $type){
        if(mb_strtolower($name) === mb_strtolower($category)){
            $matchType = $type;
            $label = $name;
            break;
        }
    }

    if($matchType === null){
        return "Choose a valid category.";
    }

    $transactionKind = ($modeSign === "-") ? "expense" : "income";
    $allowed = ($modeSign === "-") ? CATEGORY_EXPENSE : CATEGORY_INCOME;

    if($matchType === CATEGORY_BOTH || $matchType === $allowed){
        return null;
    }

    return "{$label} cannot be used for an {$transactionKind} transaction.";
}

function save_custom_category(object $pdo, int $userId, string $name, string $type = CATEGORY_BOTH){
    $name = trim($name);

    if($name === ""){
        return ["ok" => false, "error" => "Category name is required.", "categories" => get_custom_categories($pdo, $userId)];
    }

    if(mb_strlen($name) > MAX_CATEGORY_NAME_LENGTH){
        return ["ok" => false, "error" => "Category name must be " . MAX_CATEGORY_NAME_LENGTH . " characters or fewer.", "categories" => get_custom_categories($pdo, $userId)];
    }

    if(!in_array($type, [CATEGORY_EXPENSE, CATEGORY_INCOME, CATEGORY_BOTH], true)){
        return ["ok" => false, "error" => "Choose a valid category type.", "categories" => get_custom_categories($pdo, $userId)];
    }

    $existing = get_custom_category_rows($pdo, $userId);
    $existingNames = array_map(function(array $row){
        return $row["name"];
    }, $existing);

    if(count($existing) >= MAX_CUSTOM_CATEGORIES){
        return ["ok" => false, "error" => "You can have at most " . MAX_CUSTOM_CATEGORIES . " custom categories.", "categories" => $existingNames];
    }

    foreach(PREDEFINED_CATEGORIES as $known){
        if(mb_strtolower($known) === mb_strtolower($name)){
            return ["ok" => false, "error" => "That category already exists.", "categories" => $existingNames];
        }
    }

    foreach($existingNames as $known){
        if(mb_strtolower($known) === mb_strtolower($name)){
            return ["ok" => false, "error" => "That category already exists.", "categories" => $existingNames];
        }
    }

    $existing[] = ["name" => $name, "type" => $type];
    $encoded = json_encode($existing, JSON_UNESCAPED_UNICODE);
    if($encoded === false || strlen($encoded) > 2500){
        /* The typed storage shape is longer than the legacy name list, so
           this limit guards on the canonical shape actually written. */
        return ["ok" => false, "error" => "Category list would exceed its storage limit.", "categories" => $existingNames];
    }

    $sql = "UPDATE users SET categories = :categories WHERE id = :id; ";

    $statement = $pdo -> prepare($sql);
    $statement -> bindParam(":categories", $encoded);
    $statement -> bindParam(":id", $userId, PDO::PARAM_INT);
    $statement -> execute();

    return ["ok" => true, "error" => null, "categories" => array_merge($existingNames, [$name])];
}

/* ---- Manage Categories (Sprint 15, 29 Oct 2026) ---------------------------- */

/* Shared shape validator for typed category storage. */
function category_type_is_valid(string $type){
    return in_array($type, [CATEGORY_EXPENSE, CATEGORY_INCOME, CATEGORY_BOTH], true);
}

/* Unique-against-others check: a name must not collide case-insensitively
   with a predefined category or with any OTHER custom row. Excluding self
   is what makes "custom1" -> "Custom1" (same word, new casing) legal. */
function category_name_taken(object $pdo, int $userId, string $name, string $except = ""): bool{
    foreach(PREDEFINED_CATEGORIES as $known){
        if(mb_strtolower($known) === mb_strtolower($name)){
            return true;
        }
    }
    foreach(get_custom_category_rows($pdo, $userId) as $row){
        if($row["name"] === $except){
            continue;
        }
        if(mb_strtolower($row["name"]) === mb_strtolower($name)){
            return true;
        }
    }
    return false;
}

/* Rename a custom category AND relabel every past transaction that used it
   (user rule: History/Summary reflect the new name). One PDO transaction —
   the blob rewrite and the transactions UPDATE succeed or fail together.
   Predefined categories never reach here (UI-gated + endpoint-validated:
   rename targets must exist as custom rows). */
function rename_custom_category(object $pdo, int $userId, string $old, string $new){
    $old = trim($old);
    $new = trim($new);

    if($new === ""){
        return ["ok" => false, "error" => "Category name is required."];
    }
    if(mb_strlen($new) > MAX_CATEGORY_NAME_LENGTH){
        return ["ok" => false, "error" => "Category name must be " . MAX_CATEGORY_NAME_LENGTH . " characters or fewer."];
    }
    if(!category_name_taken($pdo, $userId, $old)){
        return ["ok" => false, "error" => "Choose a valid category."];
    }
    if(category_name_taken($pdo, $userId, $new, $old)){
        return ["ok" => false, "error" => "That category already exists."];
    }

    $rows = get_custom_category_rows($pdo, $userId);
    foreach($rows as $index => $row){
        if(mb_strtolower($row["name"]) === mb_strtolower($old)){
            $rows[$index]["name"] = $new;
        }
    }
    $encoded = json_encode($rows, JSON_UNESCAPED_UNICODE);
    if($encoded === false || strlen($encoded) > 2500){
        return ["ok" => false, "error" => "Category list would exceed its storage limit."];
    }

    $pdo -> beginTransaction();
    try{
        /* transactions.category is varchar(30) under a case-insensitive
           collation, so the WHERE already matches "custom1" and "Custom1"
           rows alike. Comment text is untouched. */
        $statement = $pdo -> prepare("UPDATE transactions SET category = :new WHERE category = :old; ");
        $statement -> bindParam(":new", $new);
        $statement -> bindParam(":old", $old);
        $statement -> execute();

        $statement = $pdo -> prepare("UPDATE users SET categories = :categories WHERE id = :id; ");
        $statement -> bindParam(":categories", $encoded);
        $statement -> bindParam(":id", $userId, PDO::PARAM_INT);
        $statement -> execute();

        $pdo -> commit();
    }
    catch(PDOException $e){
        $pdo -> rollBack();
        throw $e;
    }

    return ["ok" => true, "error" => null];
}

/* Remove a custom category: picker/management only — past transactions
   keep the stored string and keep labeling in History/Summary (user rule,
   stated verbatim in the remove modal). Single UPDATE, no transaction. */
function remove_custom_category(object $pdo, int $userId, string $name){
    $name = trim($name);

    $isCustom = false;
    foreach(get_custom_category_rows($pdo, $userId) as $row){
        if(mb_strtolower($row["name"]) === mb_strtolower($name)){
            $isCustom = true;
            break;
        }
    }
    if(!$isCustom){
        return ["ok" => false, "error" => "Choose a valid category."];
    }

    $rows = array_values(array_filter(get_custom_category_rows($pdo, $userId),
        function(array $row) use ($name){
            return mb_strtolower($row["name"]) !== mb_strtolower($name);
        }));
    $encoded = json_encode($rows, JSON_UNESCAPED_UNICODE);
    if($encoded === false || strlen($encoded) > 2500){
        return ["ok" => false, "error" => "Category list would exceed its storage limit."];
    }

    $sql = "UPDATE users SET categories = :categories WHERE id = :id; ";
    $statement = $pdo -> prepare($sql);
    $statement -> bindParam(":categories", $encoded);
    $statement -> bindParam(":id", $userId, PDO::PARAM_INT);
    $statement -> execute();

    return ["ok" => true, "error" => null];
}

/* Hide a built-in category from future transactions. Past transactions
   keep the stored name; reset_default_categories() restores all built-ins. */
function exclude_predefined_category(object $pdo, int $userId, string $name){
    $name = trim($name);
    $canonical = null;
    foreach(array_keys(PREDEFINED_PICKABLE_CATEGORIES) as $known){
        if(mb_strtolower($known) === mb_strtolower($name)){
            $canonical = $known;
            break;
        }
    }
    if($canonical === null){
        return ["ok" => false, "error" => "Choose a valid built-in category."];
    }

    $excluded = get_excluded_categories($pdo, $userId);
    if(!in_array($canonical, $excluded, true)){
        $excluded[] = $canonical;
    }
    $encoded = json_encode($excluded, JSON_UNESCAPED_UNICODE);
    if($encoded === false || strlen($encoded) > 1000){
        return ["ok" => false, "error" => "Category list would exceed its storage limit."];
    }

    $sql = "UPDATE users SET excluded_categories = :excluded WHERE id = :id; ";
    $statement = $pdo -> prepare($sql);
    $statement -> bindParam(":excluded", $encoded);
    $statement -> bindParam(":id", $userId, PDO::PARAM_INT);
    $statement -> execute();

    return ["ok" => true, "error" => null];
}

/* Restore every built-in category and its default type. User-added
   categories, transactions and history are deliberately left untouched. */
function reset_default_categories(object $pdo, int $userId){
    $sql = "UPDATE users SET excluded_categories = '[]', category_overrides = '{}' WHERE id = :id; ";
    $statement = $pdo -> prepare($sql);
    $statement -> bindParam(":id", $userId, PDO::PARAM_INT);
    $statement -> execute();

    return ["ok" => true, "error" => null];
}

/* Save Changes over the whole section: the staged name => type map covers
   EVERY pickable category. Predefined entries are written as overrides
   (storing the const value back is redundant but harmless); customs are
   written back into the blob.
   Both live in the same users row, so one UPDATE, no transaction needed. */
function save_category_types(object $pdo, int $userId, array $types){
    $universe = category_type_map($pdo, $userId);
    $universeLower = [];
    foreach($universe as $name => $type){
        $universeLower[mb_strtolower($name)] = [$name, $type];
    }

    $overrides = [];
    $customTypes = [];
    foreach($types as $name => $type){
        $key = mb_strtolower((string) $name);
        if(!isset($universeLower[$key])){
            return ["ok" => false, "error" => "Choose a valid category."];
        }
        if(!category_type_is_valid((string) $type)){
            return ["ok" => false, "error" => "Choose a valid category type."];
        }

        [$canonical] = $universeLower[$key];
        if(isset(PREDEFINED_PICKABLE_CATEGORIES[$canonical])){
            $overrides[$canonical] = (string) $type;
        }
        else{
            $customTypes[$key] = (string) $type;
        }
    }

    $rows = get_custom_category_rows($pdo, $userId);
    foreach($rows as $index => $row){
        $key = mb_strtolower($row["name"]);
        if(isset($customTypes[$key])){
            $rows[$index]["type"] = $customTypes[$key];
        }
    }
    $encodedCategories = json_encode($rows, JSON_UNESCAPED_UNICODE);
    $encodedOverrides = json_encode($overrides, JSON_UNESCAPED_UNICODE);
    if($encodedCategories === false || $encodedOverrides === false
       || strlen($encodedCategories) > 2500 || strlen($encodedOverrides) > 2500){
        return ["ok" => false, "error" => "Category list would exceed its storage limit."];
    }

    $sql = "UPDATE users SET category_overrides = :overrides, categories = :categories WHERE id = :id; ";
    $statement = $pdo -> prepare($sql);
    $statement -> bindParam(":overrides", $encodedOverrides);
    $statement -> bindParam(":categories", $encodedCategories);
    $statement -> bindParam(":id", $userId, PDO::PARAM_INT);
    $statement -> execute();

    return ["ok" => true, "error" => null];
}

/* The confirm modals' "Do not show this again" checkboxes persist in the
   users row (per user decision — no localStorage). Passed along in the
   same fetch call as the confirming action (skip_confirm=1), so the flag
   costs no extra roundtrip. */
function set_confirmation_skip(object $pdo, int $userId, string $kind){
    $column = match($kind){
        "rename" => "skip_rename_confirm",
        "remove" => "skip_remove_confirm",
        default => null,
    };
    if($column === null){
        return;
    }

    $sql = "UPDATE users SET {$column} = 1 WHERE id = :id; ";
    $statement = $pdo -> prepare($sql);
    $statement -> bindParam(":id", $userId, PDO::PARAM_INT);
    $statement -> execute();
}

function get_user(object $pdo, int $id){
    $sql = "SELECT * FROM users WHERE id = :id; ";
    $statement = $pdo -> prepare($sql);
    $statement->bindParam(":id", $id);
    $statement->execute();

    $result = $statement->fetch(PDO::FETCH_ASSOC);
    return $result;
}

/* First-visit gate for the landing page (index.php + the dashboard's
   redirect). Single-account, no sessions (docs §10) — "first visit" is
   simply users.username being empty/blank. Accepts the get_user() row and
   tolerates false (missing row) as unnamed rather than type-fatal-ing. */
function username_is_missing($user){
    return trim((string) ($user["username"] ?? "")) === "";
}

function save_username(object $pdo, int $userId, string $name){
    $sql = "UPDATE users SET username = :username WHERE id = :id; ";
    $statement = $pdo -> prepare($sql);
    $statement -> bindParam(":username", $name);
    $statement -> bindParam(":id", $userId, PDO::PARAM_INT);
    $statement -> execute();
}

/* ---- Settings wipe actions (Sprint 12, 29 Oct 2026) ---------------------- */

/* Shared DELETE over the four data tables. Needs an open PDO transaction
   (house pattern, like insert_transaction). Table names are static here —
   never user input, so no count_rows() allowlist is needed. */
function wipe_record_tables(object $pdo){
    $pdo -> prepare("DELETE FROM wallets") -> execute();
    foreach(["transactions", "goal_investments", "goals", "archived_goals"] as $table){
        $pdo -> prepare("DELETE FROM $table; ") -> execute();
    }
}

/* "Clear data & reset balance" (Settings): erases every record and zeroes
   the balance, keeping the name; the custom categories survive unless
   $alsoClearCategories (the modal checkbox). One transaction — a failure
   must leave nothing half-wiped (§7). */
function clear_records_and_balance(object $pdo, int $userId, bool $alsoClearCategories){
    $pdo -> beginTransaction();

    try{
        wipe_record_tables($pdo);

        $sql = "UPDATE users SET balance = 0"
             . ($alsoClearCategories
                ? ", categories = '[]', category_overrides = '{}',
                   excluded_categories = '[]',
                   skip_rename_confirm = 0, skip_remove_confirm = 0"
                : "")
             . " WHERE id = :id; ";
        $statement = $pdo -> prepare($sql);
        $statement -> bindParam(":id", $userId, PDO::PARAM_INT);
        $statement -> execute();

        $pdo -> commit();
        return true;
    }
    catch(PDOException $e){
        $pdo -> rollBack();
        throw $e;
    }
}

/* "Delete account (factory reset)" (Settings): the users row must keep
   existing (§7 — every route is get_user($pdo, 1) and the landing gate is
   "username empty", not "row absent"), so a delete MEANS the full wipe plus
   clearing the identity: balance 0, categories [], username ''. The gate
   then re-opens and the app reads as a fresh install. */
function factory_reset_user(object $pdo, int $userId){
    $pdo -> beginTransaction();

    try{
        wipe_record_tables($pdo);

        /* Column list owned with the Sprint 15 schema: a factory reset also
           resets category-type overrides and the confirm-skip flags, so no
           preference outlives the identity it belonged to. */
        $sql = "UPDATE users SET balance = 0, categories = '[]',
                       category_overrides = '{}',
                       excluded_categories = '[]',
                       skip_rename_confirm = 0, skip_remove_confirm = 0,
                       username = '' WHERE id = :id; ";
        $statement = $pdo -> prepare($sql);
        $statement -> bindParam(":id", $userId, PDO::PARAM_INT);
        $statement -> execute();

        $pdo -> commit();
        return true;
    }
    catch(PDOException $e){
        $pdo -> rollBack();
        throw $e;
    }
}

/* Counter reset AFTER the wipe commits — ALTER TABLE is DDL and implicitly
   commits in MariaDB, so it can never share the transaction above (same
   reason TRUNCATE is deliberately not used in wipe_record_tables). Static
   table names; gives demo-fresh id numbering after Clear / factory reset. */
function reset_record_counters(object $pdo){
    foreach(["transactions", "goal_investments", "goals", "archived_goals", "wallets"] as $table){
        $pdo -> prepare("ALTER TABLE $table AUTO_INCREMENT = 1; ") -> execute();
    }
}

function get_recent_transactions(object $pdo, int $limit = 5){
    $limit = max(1, (int) $limit);

    $sql = "SELECT date, category, mode, amount
            FROM transactions
            ORDER BY date DESC, id DESC
            LIMIT $limit; ";

    $statement = $pdo -> prepare($sql);
    $statement->execute();

    return $statement->fetchAll(PDO::FETCH_ASSOC);
}

function sum_amount(object $pdo, string $mode, string $start, string $end){
    $sql = "SELECT COALESCE(SUM(amount), 0) AS total
            FROM transactions
            WHERE mode = :mode
              AND date BETWEEN :start AND :end; ";

    $statement = $pdo -> prepare($sql);
    $statement->bindParam(":mode", $mode);
    $statement->bindParam(":start", $start);
    $statement->bindParam(":end", $end);
    $statement->execute();

    $result = $statement->fetch(PDO::FETCH_ASSOC);
    return (int) $result["total"];
}

function count_rows(object $pdo, string $table){
    $allowed = ["transactions", "goals", "users"];
    if(!in_array($table, $allowed, true)){
        throw new InvalidArgumentException("Unknown table: $table");
    }

    $sql = "SELECT COUNT(*) AS total FROM $table; ";
    $statement = $pdo -> prepare($sql);
    $statement->execute();

    $result = $statement->fetch(PDO::FETCH_ASSOC);
    return (int) $result["total"];
}

function week_range(DateTimeImmutable $today){
    return [
        $today->modify("monday this week")->format("Y-m-d"),
        $today->modify("sunday this week")->format("Y-m-d"),
    ];
}

function month_range(DateTimeImmutable $today){
    return [
        $today->modify("first day of this month")->format("Y-m-d"),
        $today->modify("last day of this month")->format("Y-m-d"),
    ];
}

function peso(int $amount){
    /* The actual UTF-8 ₱ glyph, not an HTML entity: peso() output passes
       through htmlspecialchars() inside error alerts and attribute values,
       where an entity double-escapes — the take-back cap message used to
       render the literal string '&#8369;0.' in the browser (fixed 27 Oct). */
    return "\u{20B1}" . number_format($amount);
}

function mode_label(string $mode){
    $mode = trim($mode);
    if($mode === "+") return "Income";
    if($mode === "-") return "Expense";
    return "Transfer";
}

function mode_is_income(string $mode){
    return trim($mode) === "+";
}

/* Core write used by create_transaction() and the goal investment flows.
   Assumes an OPEN pdo transaction; commits/rollbacks are the caller's job.
   Returns the new transaction id. */
function insert_transaction(object $pdo, string $mode, int $amount, string $category, ?string $comment, int $userId, int $goal = 0, ?int $walletId = null, ?int $transferWalletId = null){
    $sql = "INSERT INTO transactions (date, amount, mode, category, comment, goal, wallet_id, transfer_wallet_id)
            VALUES (CURDATE(), :amount, :mode, :category, :comment, :goal, :wallet_id, :transfer_wallet_id); ";

    $statement = $pdo -> prepare($sql);
    $statement -> bindParam(":amount", $amount, PDO::PARAM_INT);
    $statement -> bindParam(":mode", $mode);
    $statement -> bindParam(":category", $category);
    $statement -> bindParam(":comment", $comment);
    $statement -> bindParam(":goal", $goal, PDO::PARAM_INT);
    $statement -> bindParam(":wallet_id", $walletId, PDO::PARAM_INT);
    $statement -> bindParam(":transfer_wallet_id", $transferWalletId, PDO::PARAM_INT);
    $statement -> execute();

    $operator = $mode === "+" ? "+" : "-";

    $balanceSql = "UPDATE users SET balance = balance $operator :amount WHERE id = :id; ";

    $balanceStatement = $pdo -> prepare($balanceSql);
    $balanceStatement -> bindParam(":amount", $amount, PDO::PARAM_INT);
    $balanceStatement -> bindParam(":id", $userId, PDO::PARAM_INT);
    $balanceStatement -> execute();

    if($walletId !== null){
        $amountCheck = $operator === "-" ? $amount : MAX_AMOUNT - $amount;
        $walletSql = $operator === "-"
            ? "UPDATE wallets SET balance = balance - :amount
               WHERE id = :wallet_id AND user_id = :id AND balance >= :amount_check; "
            : "UPDATE wallets SET balance = balance + :amount
               WHERE id = :wallet_id AND user_id = :id AND balance <= :amount_check; ";
        $walletStatement = $pdo -> prepare($walletSql);
        $walletStatement -> bindParam(":amount", $amount, PDO::PARAM_INT);
        $walletStatement -> bindParam(":amount_check", $amountCheck, PDO::PARAM_INT);
        $walletStatement -> bindParam(":wallet_id", $walletId, PDO::PARAM_INT);
        $walletStatement -> bindParam(":id", $userId, PDO::PARAM_INT);
        $walletStatement -> execute();
        if($walletStatement -> rowCount() !== 1){
            throw new InvalidArgumentException("Choose a valid wallet.");
        }
    }

    return (int) $pdo -> lastInsertId();
}

function create_transaction(object $pdo, string $mode, int $amount, string $category, ?string $comment, int $userId, int $goal = 0, ?int $walletId = null, ?int $transferWalletId = null){
    $pdo -> beginTransaction();

    try{
        $transactionId = insert_transaction($pdo, $mode, $amount, $category, $comment, $userId, $goal, $walletId, $transferWalletId);

        $pdo -> commit();
        return $transactionId;
    }
    catch(InvalidArgumentException $e){
        $pdo -> rollBack();
        throw $e;
    }
    catch(PDOException $e){
        $pdo -> rollBack();
        throw $e;
    }
}

function valid_date(string $value){
    if(!preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $value, $m)){
        return false;
    }
    return checkdate((int) $m[2], (int) $m[3], (int) $m[1]);
}

function get_filtered_transactions(object $pdo, string $mode, string $start, string $end, int $limit, int $offset, bool $goalOnly = false, int $walletId = 0, string $category = ""){
    $limit = max(1, (int) $limit);
    $offset = max(0, (int) $offset);

    $where = ["date BETWEEN :start AND :end"];
    if($mode !== ""){
        $where[] = "mode = :mode";
    }
    /* "Goal" tab: every goal-related transaction regardless of direction. */
    if($goalOnly){
        $where[] = "goal = 1";
    }
    if($walletId > 0){
        $where[] = "(t.wallet_id = :wallet_id OR t.transfer_wallet_id = :wallet_id)";
    }
    if($category !== ""){
        $where[] = "t.category = :category";
    }

    $sql = "SELECT t.id, t.date, t.category, t.comment, t.mode, t.amount,
                   t.wallet_id, t.transfer_wallet_id, w.name AS wallet_name
            FROM transactions t
            LEFT JOIN wallets w ON w.id = t.wallet_id
            WHERE " . implode(" AND ", $where) . "
            ORDER BY t.date DESC, t.id DESC
            LIMIT $limit OFFSET $offset; ";

    $statement = $pdo -> prepare($sql);
    if($mode !== ""){
        $statement -> bindParam(":mode", $mode);
    }
    $statement -> bindParam(":start", $start);
    $statement -> bindParam(":end", $end);
    if($walletId > 0){
        $statement -> bindParam(":wallet_id", $walletId, PDO::PARAM_INT);
    }
    if($category !== ""){
        $statement -> bindParam(":category", $category);
    }
    $statement -> execute();

    return $statement -> fetchAll(PDO::FETCH_ASSOC);
}

function count_filtered_transactions(object $pdo, string $mode, string $start, string $end, bool $goalOnly = false, int $walletId = 0, string $category = ""){
    $where = ["date BETWEEN :start AND :end"];
    if($mode !== ""){
        $where[] = "mode = :mode";
    }
    if($goalOnly){
        $where[] = "goal = 1";
    }
    if($walletId > 0){
        $where[] = "(wallet_id = :wallet_id OR transfer_wallet_id = :wallet_id)";
    }
    if($category !== ""){
        $where[] = "category = :category";
    }

    $sql = "SELECT COUNT(*) AS total
            FROM transactions
            WHERE " . implode(" AND ", $where) . "; ";

    $statement = $pdo -> prepare($sql);
    if($mode !== ""){
        $statement -> bindParam(":mode", $mode);
    }
    $statement -> bindParam(":start", $start);
    $statement -> bindParam(":end", $end);
    if($walletId > 0){
        $statement -> bindParam(":wallet_id", $walletId, PDO::PARAM_INT);
    }
    if($category !== ""){
        $statement -> bindParam(":category", $category);
    }
    $statement -> execute();

    $result = $statement -> fetch(PDO::FETCH_ASSOC);
    return (int) $result["total"];
}

/* Categories offered by the History filter for the selected Type. Combines
   the user's typed category map with categories already present in
   transactions, so system rows and removed custom categories stay filterable. */
function get_history_categories(object $pdo, int $userId, string $typeInput, string $mode, bool $goalOnly){
    $options = [];
    $seen = [];
    $add = function(string $name) use (&$options, &$seen){
        $name = trim($name);
        if($name === "") return;
        $key = mb_strtolower($name);
        if(isset($seen[$key])) return;
        $seen[$key] = true;
        $options[] = $name;
    };

    foreach(category_type_map($pdo, $userId) as $name => $type){
        $allowed = $typeInput === "all"
            || ($typeInput === "income" && in_array($type, [CATEGORY_INCOME, CATEGORY_BOTH], true))
            || ($typeInput === "expense" && in_array($type, [CATEGORY_EXPENSE, CATEGORY_BOTH], true));
        if($allowed) $add($name);
    }

    /* System-written categories. Goal Investment can appear in income,
       expense and goal results depending on the goal action. */
    if(in_array($typeInput, ["all", "income", "expense", "goal"], true)) $add(GOAL_CATEGORY);
    if(in_array($typeInput, ["all", "transfer"], true)) $add("Money Transfer");
    if(in_array($typeInput, ["all", "expense"], true)) $add("Transfer Fee");

    $where = [];
    if($goalOnly){
        $where[] = "goal = 1";
    }
    elseif($mode !== ""){
        $where[] = "mode = :mode";
    }
    $sql = "SELECT DISTINCT category FROM transactions";
    if($where) $sql .= " WHERE " . implode(" AND ", $where);
    $sql .= " ORDER BY category ASC; ";

    $statement = $pdo -> prepare($sql);
    if(!$goalOnly && $mode !== "") $statement -> bindParam(":mode", $mode);
    $statement -> execute();
    foreach($statement -> fetchAll(PDO::FETCH_ASSOC) as $row){
        $add((string) $row["category"]);
    }

    usort($options, "strnatcasecmp");
    return $options;
}

function get_first_transaction_year(object $pdo){
    $sql = "SELECT YEAR(MIN(date)) AS min_year FROM transactions; ";

    $statement = $pdo -> prepare($sql);
    $statement -> execute();

    $row = $statement -> fetch(PDO::FETCH_ASSOC);

    return $row["min_year"] === null ? null : (int) $row["min_year"];
}

function week_options(array $yearRange, string $maxMonday){
    $options = [];
    $seen = [];

    foreach($yearRange as $year){
        /* First Monday of the ISO year; guard is a loop-safety net only. */
        $cursor = (new DateTimeImmutable())->setISODate($year, 1);
        $guard = 0;

        while($guard++ < 60 && (int) $cursor->format("o") === $year){
            $monday = $cursor;
            /* No future weeks: the in-progress week is selectable, the next one is not. */
            if($monday->format("Y-m-d") <= $maxMonday){
                $sunday = $cursor->modify("+6 days");
                $label = $monday->format("M j") . " \u{2013} " . $sunday->format("M j, Y");
                $value = $monday->format("Y-m-d");
                $options[] = ["value" => $value, "label" => $label];
                $seen[$value] = true;
            }
            $cursor = $cursor->modify("+7 days");
        }
    }

    /* The in-progress week can start in the previous ISO year (e.g. the
       Dec 28–Jan 3 week when the earliest allowed year is the new year).
       Always offer it so "This Week" is also available as an explicit pick. */
    if(!isset($seen[$maxMonday])){
        $monday = new DateTimeImmutable($maxMonday);
        $sunday = $monday->modify("+6 days");
        $options[] = [
            "value" => $maxMonday,
            "label" => $monday->format("M j") . " \u{2013} " . $sunday->format("M j, Y"),
        ];
    }

    /* Latest first. */
    return array_reverse($options);
}

function month_options(array $yearRange, string $maxMonth){
    $monthNames = [
        "January", "February", "March", "April", "May", "June",
        "July", "August", "September", "October", "November", "December",
    ];

    $options = [];

    foreach($yearRange as $year){
        foreach($monthNames as $index => $monthName){
            $monthNumber = $index + 1;
            $value = sprintf("%04d-%02d", $year, $monthNumber);
            /* No future months within the current year. */
            if($value <= $maxMonth){
                $options[] = ["value" => $value, "label" => $monthName . " " . $year];
            }
        }
    }

    /* Latest first. */
    return array_reverse($options);
}

function year_options(array $yearRange){
    $options = [];

    foreach(array_reverse($yearRange) as $year){
        $value = sprintf("%04d", $year);
        $options[] = ["value" => $value, "label" => $value];
    }

    return $options;
}

/* Shared Daily/Weekly/Monthly/Yearly (+ optionally All Time) period parsing
   used by summary.php and history.php. Reads view/date/week/month/year from
   the request, validates the ACTIVE view's picker against the generated
   option lists, and returns everything both pages need to render the shared
   partial and build their URLs. */
function resolve_period(object $pdo, array $request, DateTimeImmutable $today, array $options){
    $allowAll = !empty($options["allowAll"]);

    $firstYear = get_first_transaction_year($pdo);
    $todayYear = (int) $today->format("Y");
    /* Picker range: earliest recorded transaction year through the current
       year. No separate year-visibility state is needed; selecting a week or
       month from an older year works directly. */
    $minYear = min($firstYear ?? $todayYear, $todayYear);
    $todayWeekMonday = $today->modify("monday this week")->format("Y-m-d");
    $todayMonth = $today->format("Y-m");

    $allowedViews = $allowAll ? ["all", "daily", "weekly", "monthly", "yearly"] : ["daily", "weekly", "monthly", "yearly"];
    $defaultView = $allowAll ? "all" : "daily";

    $viewInput = trim($request["view"] ?? "");
    $view = in_array($viewInput, $allowedViews, true) ? $viewInput : $defaultView;

    $yearRange = range($minYear, $todayYear);
    /* Latest first. */
    $weekOptions = week_options($yearRange, $todayWeekMonday);
    $monthOptions = month_options($yearRange, $todayMonth);
    $yearOptions = year_options($yearRange);

    $errors = [];

    /* Always defined: every picker row renders on every view (hidden on
       non-matching views), see docs §9 gotcha #3. */
    $pickedDate = $today;
    $pickedWeek = $today->modify("monday this week");
    $pickedMonth = null;

    $dateInput = trim($request["date"] ?? "");
    $weekInput = trim($request["week"] ?? "");
    $monthInput = trim($request["month"] ?? "");
    $yearInput = trim($request["year"] ?? "");

    if($view === "all"){
        $start = "1000-01-01";
        $end = "9999-12-31";
        $rangeLabel = "All time";
    }
    elseif($view === "daily"){
        if($dateInput === ""){
            $pickedDate = $today;
        }
        elseif(valid_date($dateInput)){
            $pickedDate = new DateTimeImmutable($dateInput);
        }
        else{
            $errors[] = "The date is not a valid date.";
            $pickedDate = $today;
        }

        $start = $pickedDate->format("Y-m-d");
        $end = $start;
        $rangeLabel = $pickedDate->format("D, M j, Y");
    }
    elseif($view === "weekly"){
        if($weekInput === ""){
            $pickedWeek = $today->modify("monday this week");
        }
        elseif(in_array($weekInput, array_column($weekOptions, "value"), true)){
            $pickedWeek = new DateTimeImmutable($weekInput);
        }
        else{
            $errors[] = "The week is not an available week.";
            $pickedWeek = $today->modify("monday this week");
        }

        [$start, $end] = week_range($pickedWeek);
        $rangeLabel = $pickedWeek->format("M j") . " \u{2013} " . $pickedWeek->modify("+6 days")->format("M j, Y");
    }
    elseif($view === "yearly"){
        if($yearInput === ""){
            $pickedYearNumber = $todayYear;
        }
        elseif(in_array($yearInput, array_column($yearOptions, "value"), true)){
            $pickedYearNumber = (int) $yearInput;
        }
        else{
            $errors[] = "The year is not an available year.";
            $pickedYearNumber = $todayYear;
        }

        $start = sprintf("%04d-01-01", $pickedYearNumber);
        $end = sprintf("%04d-12-31", $pickedYearNumber);
        $rangeLabel = sprintf("%04d", $pickedYearNumber);
    }
    else{
        if($monthInput === ""){
            $pickedMonth = null; /* "This Month" */
        }
        elseif(in_array($monthInput, array_column($monthOptions, "value"), true)){
            [$pickedYear, $pickedMonthNumber] = array_map("intval", explode("-", $monthInput));
            $pickedMonth = $today->setDate($pickedYear, $pickedMonthNumber, 1);
        }
        else{
            $errors[] = "The month is not an available month.";
            $pickedMonth = null;
        }

        $monthAnchor = $pickedMonth ?? $today;
        [$start, $end] = month_range($monthAnchor);
        $rangeLabel = $monthAnchor->format("F Y");
    }

    /* URL state for toggle/pagination links. Only validated values are
       carried; non-active-view values are carried as previously validated. */
    $state = ["view" => $view];
    if($dateInput !== "" && valid_date($dateInput)){
        $state["date"] = $dateInput;
    }
    if($weekInput !== "" && in_array($weekInput, array_column($weekOptions, "value"), true)){
        $state["week"] = $weekInput;
    }
    if($monthInput !== "" && in_array($monthInput, array_column($monthOptions, "value"), true)){
        $state["month"] = $monthInput;
    }
    if($yearInput !== "" && in_array($yearInput, array_column($yearOptions, "value"), true)){
        $state["year"] = $yearInput;
    }

    return [
        "view" => $view,
        "start" => $start,
        "end" => $end,
        "errors" => $errors,
        "rangeLabel" => $rangeLabel,
        "pickedDate" => $pickedDate,
        "pickedWeek" => $pickedWeek,
        "pickedMonth" => $pickedMonth,
        "weekOptions" => $weekOptions,
        "monthOptions" => $monthOptions,
        "yearOptions" => $yearOptions,
        "state" => $state,
    ];
}

function sum_by_category(object $pdo, string $start, string $end, string $mode){
    /* "+"/"-" only (validated by the callers); the GROUP BY column is static
       SQL text, not user data. */
    $sql = "SELECT COALESCE(NULLIF(category, ''), 'Uncategorized') AS category,
                   SUM(amount) AS total
            FROM transactions
            WHERE mode = :mode
              AND date BETWEEN :start AND :end
            GROUP BY category
            ORDER BY total DESC, category ASC; ";

    $statement = $pdo -> prepare($sql);
    $statement -> bindParam(":mode", $mode);
    $statement -> bindParam(":start", $start);
    $statement -> bindParam(":end", $end);
    $statement -> execute();

    $rows = $statement -> fetchAll(PDO::FETCH_ASSOC);

    $result = [];
    foreach($rows as $row){
        $result[] = ["category" => $row["category"], "total" => (int) $row["total"]];
    }
    return $result;
}

/* ---------- Goals ---------- */

function get_goals(object $pdo){
    $sql = "SELECT id, name, target_amount, target_date, investment, completed, date_completed
            FROM goals
            ORDER BY id ASC; ";

    $statement = $pdo -> prepare($sql);
    $statement -> execute();

    return $statement -> fetchAll(PDO::FETCH_ASSOC);
}

function get_goal(object $pdo, int $id){
    $sql = "SELECT id, name, target_amount, target_date, investment, completed, date_completed
            FROM goals
            WHERE id = :id; ";

    $statement = $pdo -> prepare($sql);
    $statement -> bindParam(":id", $id, PDO::PARAM_INT);
    $statement -> execute();

    $row = $statement -> fetch(PDO::FETCH_ASSOC);
    return $row === false ? null : $row;
}

function create_goal(object $pdo, string $name, int $targetAmount, string $targetDate){
    $sql = "INSERT INTO goals (name, target_amount, target_date, investment)
            VALUES (:name, :target_amount, :target_date, 0); ";

    $statement = $pdo -> prepare($sql);
    $statement -> bindParam(":name", $name);
    $statement -> bindParam(":target_amount", $targetAmount, PDO::PARAM_INT);
    $statement -> bindParam(":target_date", $targetDate);
    $statement -> execute();

    return true;
}

function update_goal(object $pdo, int $id, string $name, int $targetAmount, string $targetDate){
    $sql = "UPDATE goals
            SET name = :name, target_amount = :target_amount, target_date = :target_date
            WHERE id = :id; ";

    $statement = $pdo -> prepare($sql);
    $statement -> bindParam(":name", $name);
    $statement -> bindParam(":target_amount", $targetAmount, PDO::PARAM_INT);
    $statement -> bindParam(":target_date", $targetDate);
    $statement -> bindParam(":id", $id, PDO::PARAM_INT);
    $statement -> execute();

    return true;
}

/* Explicit completion (24 Oct 2026 revision, 26 Oct): reaching the target
   is no longer derived — the user confirms it. Records the completion date.
   Callers validate "not already completed" and "investment >= target" first. */
function mark_goal_complete(object $pdo, int $id){
    $sql = "UPDATE goals
            SET completed = 1, date_completed = CURDATE()
            WHERE id = :id; ";

    $statement = $pdo -> prepare($sql);
    $statement -> bindParam(":id", $id, PDO::PARAM_INT);
    $statement -> execute();

    return true;
}

/* Deletes the goal and its investment ledger rows in one atomic write.
   The ledger has no FK by design (house style), so cleanup is app-level.
   Transactions already recorded through investing stay in history. */
function delete_goal(object $pdo, int $id){
    $pdo -> beginTransaction();

    try{
        $ledgerSql = "DELETE FROM goal_investments WHERE goal_id = :id; ";

        $ledgerStatement = $pdo -> prepare($ledgerSql);
        $ledgerStatement -> bindParam(":id", $id, PDO::PARAM_INT);
        $ledgerStatement -> execute();

        $goalSql = "DELETE FROM goals WHERE id = :id; ";

        $goalStatement = $pdo -> prepare($goalSql);
        $goalStatement -> bindParam(":id", $id, PDO::PARAM_INT);
        $goalStatement -> execute();

        $pdo -> commit();
        return true;
    }
    catch(PDOException $e){
        $pdo -> rollBack();
        throw $e;
    }
}

/* Investment ledger for one goal, joined to its transaction for the date.
   Ordered latest first. */
function get_goal_investments(object $pdo, int $goalId){
    $sql = "SELECT gi.id, gi.amount, gi.created_at, t.date, t.mode
            FROM goal_investments gi
            JOIN transactions t ON t.id = gi.transaction_id
            WHERE gi.goal_id = :goal_id
            ORDER BY t.date DESC, gi.id DESC; ";

    $statement = $pdo -> prepare($sql);
    $statement -> bindParam(":goal_id", $goalId, PDO::PARAM_INT);
    $statement -> execute();

    return $statement -> fetchAll(PDO::FETCH_ASSOC);
}

/* Progress percent for badges/bars; floors and never exceeds 100. */
function goal_share(int $investment, int $targetAmount){
    if($targetAmount <= 0){
        return 0;
    }

    /* Two-decimal precision so micro shares stay visible (26 Oct request);
       callers format with number_format(..., 2). */
    $share = round($investment / $targetAmount * 100, 2);
    return max(0.0, min(100.0, $share));
}

/* Invest ("-" mode) or take back ("+" mode) for one goal, atomically:
   1. a real transaction (goal = 1, fixed GOAL_CATEGORY, auto comment),
   2. a signed goal_investments ledger row (+invest / -take back),
   3. the goals.investment aggregate moved the same direction.
   Returns the transaction id. Callers validate amounts (integer, and the
   take-back cap) BEFORE calling this. */
function record_goal_investment(object $pdo, int $goalId, int $amount, string $goalName, int $userId, string $mode, int $walletId){
    if(!in_array($mode, ["-", "+"], true)){
        throw new InvalidArgumentException("Invalid investment mode: $mode");
    }

    $isInvest = $mode === "-";
    $comment = ($isInvest ? "Invested in " : "Taken back from ") . $goalName;
    $ledgerAmount = $isInvest ? $amount : -$amount;

    $pdo -> beginTransaction();

    try{
        $wallet = get_wallet($pdo, $walletId, $userId);
        if($wallet === null){
            throw new InvalidArgumentException("Choose a valid wallet.");
        }
        if($isInvest && $amount > (int) $wallet["balance"]){
            throw new InvalidArgumentException("You can invest at most " . peso((int) $wallet["balance"]) . " from " . $wallet["name"] . ".");
        }
        if(!$isInvest && $amount > MAX_AMOUNT - (int) $wallet["balance"]){
            throw new InvalidArgumentException("The selected wallet balance would be too large.");
        }
        $transactionId = insert_transaction($pdo, $mode, $amount, GOAL_CATEGORY, $comment, $userId, 1, $walletId);

        $ledgerSql = "INSERT INTO goal_investments (goal_id, transaction_id, amount)
                      VALUES (:goal_id, :transaction_id, :amount); ";

        $ledgerStatement = $pdo -> prepare($ledgerSql);
        $ledgerStatement -> bindParam(":goal_id", $goalId, PDO::PARAM_INT);
        $ledgerStatement -> bindParam(":transaction_id", $transactionId, PDO::PARAM_INT);
        $ledgerStatement -> bindParam(":amount", $ledgerAmount, PDO::PARAM_INT);
        $ledgerStatement -> execute();

        $operator = $isInvest ? "+" : "-";
        $aggSql = "UPDATE goals SET investment = investment $operator :amount WHERE id = :id; ";

        $aggStatement = $pdo -> prepare($aggSql);
        $aggStatement -> bindParam(":amount", $amount, PDO::PARAM_INT);
        $aggStatement -> bindParam(":id", $goalId, PDO::PARAM_INT);
        $aggStatement -> execute();

        $pdo -> commit();
        return $transactionId;
    }
    catch(InvalidArgumentException $e){
        $pdo -> rollBack();
        throw $e;
    }
    catch(PDOException $e){
        $pdo -> rollBack();
        throw $e;
    }
}

/* ---- Wallets and transfers ------------------------------------------- */

const MAX_WALLET_NAME_LENGTH = 50;

function get_wallets(object $pdo, int $userId){
    $sql = "SELECT id, name, balance
            FROM wallets
            WHERE user_id = :id
            ORDER BY id ASC; ";
    $statement = $pdo -> prepare($sql);
    $statement -> bindParam(":id", $userId, PDO::PARAM_INT);
    $statement -> execute();
    return $statement -> fetchAll(PDO::FETCH_ASSOC);
}

function get_wallet(object $pdo, int $walletId, int $userId){
    $sql = "SELECT id, name, balance
            FROM wallets
            WHERE id = :id AND user_id = :user_id; ";
    $statement = $pdo -> prepare($sql);
    $statement -> bindParam(":id", $walletId, PDO::PARAM_INT);
    $statement -> bindParam(":user_id", $userId, PDO::PARAM_INT);
    $statement -> execute();
    $row = $statement -> fetch(PDO::FETCH_ASSOC);
    return $row === false ? null : $row;
}

function rename_wallet(object $pdo, int $walletId, int $userId, string $name){
    $name = trim($name);
    if($name === ""){
        return ["ok" => false, "error" => "Wallet/bank name is required."];
    }
    if(mb_strlen($name) > MAX_WALLET_NAME_LENGTH){
        return ["ok" => false, "error" => "Wallet/bank name must be " . MAX_WALLET_NAME_LENGTH . " characters or fewer."];
    }

    $wallet = get_wallet($pdo, $walletId, $userId);
    if($wallet === null){
        return ["ok" => false, "error" => "Choose a valid wallet/bank."];
    }

    $sql = "SELECT id FROM wallets
            WHERE user_id = :user_id
              AND id <> :wallet_id
              AND LOWER(name) = LOWER(:name)
            LIMIT 1; ";
    $statement = $pdo -> prepare($sql);
    $statement -> bindParam(":user_id", $userId, PDO::PARAM_INT);
    $statement -> bindParam(":wallet_id", $walletId, PDO::PARAM_INT);
    $statement -> bindParam(":name", $name);
    $statement -> execute();
    if($statement -> fetch() !== false){
        return ["ok" => false, "error" => "That wallet/bank already exists."];
    }

    $update = $pdo -> prepare("UPDATE wallets SET name = :name
                               WHERE id = :wallet_id AND user_id = :user_id; ");
    $update -> bindParam(":name", $name);
    $update -> bindParam(":wallet_id", $walletId, PDO::PARAM_INT);
    $update -> bindParam(":user_id", $userId, PDO::PARAM_INT);
    $update -> execute();

    return ["ok" => true, "error" => null];
}

function create_wallet(object $pdo, int $userId, string $name, int $initialBalance){
    $name = trim($name);
    if($name === ""){
        return ["ok" => false, "error" => "Wallet/bank name is required."];
    }
    if(mb_strlen($name) > MAX_WALLET_NAME_LENGTH){
        return ["ok" => false, "error" => "Wallet/bank name must be " . MAX_WALLET_NAME_LENGTH . " characters or fewer."];
    }
    if($initialBalance < 0 || $initialBalance > MAX_AMOUNT){
        return ["ok" => false, "error" => "Initial balance must be between ₱0 and " . peso(MAX_AMOUNT) . "."];
    }

    $total = $pdo -> prepare("SELECT COALESCE(SUM(balance), 0) AS total
                              FROM wallets WHERE user_id = :user_id; ");
    $total -> bindParam(":user_id", $userId, PDO::PARAM_INT);
    $total -> execute();
    $totalRow = $total -> fetch(PDO::FETCH_ASSOC);
    if($initialBalance > MAX_AMOUNT - (int) ($totalRow["total"] ?? 0)){
        return ["ok" => false, "error" => "The total balance across wallets would be too large."];
    }

    $sql = "SELECT id FROM wallets
            WHERE user_id = :user_id AND LOWER(name) = LOWER(:name)
            LIMIT 1; ";
    $statement = $pdo -> prepare($sql);
    $statement -> bindParam(":user_id", $userId, PDO::PARAM_INT);
    $statement -> bindParam(":name", $name);
    $statement -> execute();
    if($statement -> fetch() !== false){
        return ["ok" => false, "error" => "That wallet/bank already exists."];
    }

    $pdo -> beginTransaction();
    try{
        $insert = $pdo -> prepare("INSERT INTO wallets (user_id, name, balance)
                                   VALUES (:user_id, :name, :balance); ");
        $insert -> bindParam(":user_id", $userId, PDO::PARAM_INT);
        $insert -> bindParam(":name", $name);
        $insert -> bindParam(":balance", $initialBalance, PDO::PARAM_INT);
        $insert -> execute();
        $walletId = (int) $pdo -> lastInsertId();

        $update = $pdo -> prepare("UPDATE users SET balance = balance + :balance WHERE id = :user_id; ");
        $update -> bindParam(":balance", $initialBalance, PDO::PARAM_INT);
        $update -> bindParam(":user_id", $userId, PDO::PARAM_INT);
        $update -> execute();

        if($initialBalance > 0){
            $comment = "Added wallet \"" . $name . "\" with " . peso($initialBalance) . " balance";
            $ledger = $pdo -> prepare("INSERT INTO transactions
                (date, amount, mode, category, comment, goal, wallet_id)
                VALUES (CURDATE(), :amount, '+', 'Bank/Wallet', :comment, 0, :wallet_id); ");
            $ledger -> bindParam(":amount", $initialBalance, PDO::PARAM_INT);
            $ledger -> bindParam(":comment", $comment);
            $ledger -> bindParam(":wallet_id", $walletId, PDO::PARAM_INT);
            $ledger -> execute();
        }

        $pdo -> commit();
        return ["ok" => true, "error" => null, "id" => $walletId];
    }
    catch(PDOException $e){
        $pdo -> rollBack();
        throw $e;
    }
}

function wallet_sums(object $pdo, int $walletId, int $userId, string $start, string $end){
    $sql = "SELECT
                COALESCE(SUM(CASE WHEN mode = '+' AND wallet_id = :wallet_id THEN amount ELSE 0 END), 0) AS income,
                COALESCE(SUM(CASE WHEN mode = '-' AND wallet_id = :wallet_id_expense THEN amount ELSE 0 END), 0) AS expense
            FROM transactions
            WHERE date BETWEEN :start AND :end
              AND mode IN ('+', '-')
              AND (wallet_id = :wallet_id_income OR wallet_id = :wallet_id_expense); ";
    $statement = $pdo -> prepare($sql);
    $statement -> bindParam(":wallet_id", $walletId, PDO::PARAM_INT);
    $statement -> bindParam(":wallet_id_expense", $walletId, PDO::PARAM_INT);
    $statement -> bindParam(":wallet_id_income", $walletId, PDO::PARAM_INT);
    $statement -> bindParam(":start", $start);
    $statement -> bindParam(":end", $end);
    $statement -> execute();
    $row = $statement -> fetch(PDO::FETCH_ASSOC);
    return [
        "income" => (int) ($row["income"] ?? 0),
        "expense" => (int) ($row["expense"] ?? 0),
    ];
}

function create_wallet_transfer(object $pdo, int $userId, int $sourceId, int $destinationId, int $amount, int $fee, ?string $comment){
    $source = get_wallet($pdo, $sourceId, $userId);
    $destination = get_wallet($pdo, $destinationId, $userId);
    if($source === null || $destination === null){
        return ["ok" => false, "error" => "Choose valid source and destination wallets."];
    }
    if($sourceId === $destinationId){
        return ["ok" => false, "error" => "Source and destination wallets must be different."];
    }
    if($amount <= 0 || $amount > MAX_AMOUNT){
        return ["ok" => false, "error" => "Transfer amount must be greater than zero."];
    }
    if($fee < 0 || $fee > MAX_AMOUNT){
        return ["ok" => false, "error" => "Transfer fee must be zero or a positive whole number."];
    }
    $availableTransfer = max(0, (int) $source["balance"] - $fee);
    if($amount > $availableTransfer){
        return ["ok" => false, "error" => "You can transfer at most " . peso($availableTransfer) . " after the fee."];
    }
    if($amount > MAX_AMOUNT - (int) $destination["balance"]){
        return ["ok" => false, "error" => "The destination wallet balance would be too large."];
    }

    $pdo -> beginTransaction();
    try{
        $debit = $pdo -> prepare("UPDATE wallets SET balance = balance - :amount
                                  WHERE id = :id AND user_id = :user_id AND balance >= :check_amount; ");
        $debit -> bindParam(":amount", $amount, PDO::PARAM_INT);
        $debit -> bindParam(":check_amount", $amount, PDO::PARAM_INT);
        $debit -> bindParam(":id", $sourceId, PDO::PARAM_INT);
        $debit -> bindParam(":user_id", $userId, PDO::PARAM_INT);
        $debit -> execute();
        if($debit -> rowCount() !== 1){
            throw new InvalidArgumentException("Insufficient wallet balance.");
        }

        $credit = $pdo -> prepare("UPDATE wallets SET balance = balance + :amount
                                   WHERE id = :id AND user_id = :user_id; ");
        $credit -> bindParam(":amount", $amount, PDO::PARAM_INT);
        $credit -> bindParam(":id", $destinationId, PDO::PARAM_INT);
        $credit -> bindParam(":user_id", $userId, PDO::PARAM_INT);
        $credit -> execute();
        if($credit -> rowCount() !== 1){
            throw new InvalidArgumentException("Choose a valid destination wallet.");
        }

        $transferComment = $comment !== null && trim($comment) !== ""
            ? trim($comment)
            : "Transfer to " . $destination["name"];
        $insert = $pdo -> prepare("INSERT INTO transactions
            (date, amount, mode, category, comment, goal, wallet_id, transfer_wallet_id)
            VALUES (CURDATE(), :amount, 'transfer', 'Money Transfer', :comment, 0, :source, :destination); ");
        $insert -> bindParam(":amount", $amount, PDO::PARAM_INT);
        $insert -> bindParam(":comment", $transferComment);
        $insert -> bindParam(":source", $sourceId, PDO::PARAM_INT);
        $insert -> bindParam(":destination", $destinationId, PDO::PARAM_INT);
        $insert -> execute();

        if($fee > 0){
            insert_transaction(
                $pdo,
                "-",
                $fee,
                "Transfer Fee",
                "Fee for transfer to " . $destination["name"],
                $userId,
                0,
                $sourceId
            );
        }

        $pdo -> commit();
        return ["ok" => true, "error" => null];
    }
    catch(InvalidArgumentException $e){
        $pdo -> rollBack();
        return ["ok" => false, "error" => $e -> getMessage()];
    }
    catch(PDOException $e){
        $pdo -> rollBack();
        throw $e;
    }
}
?>