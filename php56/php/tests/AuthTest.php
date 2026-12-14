<?php
require_once __DIR__ . '/../compat56.php';

require __DIR__ . '/../Auth.php';

$pass = 0;
$fail = 0;

function ok($label, $cond, $detail = '') {
    global $pass, $fail;
    if ($cond) {
        $pass++;
        echo "[ ok ] {$label}\n";
    } else {
        $fail++;
        echo "[FAIL] {$label}" . ($detail !== '' ? " — {$detail}" : '') . "\n";
    }
}

function eq($label, $actual, $expected) {
    ok($label, $actual === $expected, 'got ' . var_export($actual, true) . ', expected ' . var_export($expected, true));
}

$tmpDir = sys_get_temp_dir() . '/ds-auth-test-' . bin2hex(random_bytes(4));
mkdir($tmpDir, 0775, true);

$pdo = new PDO('sqlite::memory:');
$pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
$pdo->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE, PDO::FETCH_ASSOC);

$auth = new Auth($pdo, [
    'dialect'  => 'sqlite',
    'rateFile' => $tmpDir . '/rate.json',
]);

// 1. Validation checks
$r = $auth->register('A', 'bad-email', '123', '123', '10.0.0.1');
ok('short name rejected', !$r['ok']);

$r = $auth->register('Alice', 'bad-email', 'Secret123', 'Secret123', '10.0.0.1');
ok('invalid email rejected', !$r['ok']);

$r = $auth->register('Alice', 'alice@example.com', 'short1', 'short1', '10.0.0.1');
ok('short password (<8) rejected', !$r['ok']);

$r = $auth->register('Alice', 'alice@example.com', 'onlyletters', 'onlyletters', '10.0.0.1');
ok('password without digits rejected', !$r['ok']);

$r = $auth->register('Alice', 'alice@example.com', 'Secret123', 'Secret124', '10.0.0.1');
ok('mismatched confirm password rejected', !$r['ok']);

// 2. Successful registration (first user becomes admin)
$r = $auth->register('Alice', 'Alice@Example.com', 'Secret123', 'Secret123', '10.0.0.2');
ok('valid registration succeeds', $r['ok']);
eq('email normalized to lowercase', (isset($r['user']['email']) ? $r['user']['email'] : ''), 'alice@example.com');
eq('first user gets admin role', (isset($r['user']['role']) ? $r['user']['role'] : ''), 'admin');
eq('session established after register', (($__c = $auth->user()['email']) !== null ? $__c : ''), 'alice@example.com');

// Duplicate email rejected
$r = $auth->register('Alice 2', 'alice@example.com', 'Secret123', 'Secret123', '10.0.0.2');
ok('duplicate email rejected', !$r['ok']);

// Second user gets member role
$r = $auth->register('Bob', 'bob@example.com', 'Secret123', 'Secret123', '10.0.0.3');
ok('second user registers', $r['ok']);
eq('second user gets member role', (isset($r['user']['role']) ? $r['user']['role'] : ''), 'member');

// 3. Logout & login
$auth->logout();
eq('logout clears current user', $auth->user(), null);

$r = $auth->login('unknown@example.com', 'Secret123', '10.0.0.4');
ok('unknown email fails login', !$r['ok']);

$r = $auth->login('alice@example.com', 'Secret123', '10.0.0.4');
ok('valid login succeeds', $r['ok']);
eq('logged in as alice', (($__c = $auth->user()['email']) !== null ? $__c : ''), 'alice@example.com');

// 4. Account lockout after 5 failed attempts
$t0 = 1700000000;
for ($i = 1; $i <= 4; $i++) {
    $r = $auth->login('bob@example.com', 'WrongPass1', '10.0.0.5', $t0 + $i);
    ok("failed attempt {$i} rejected", !$r['ok']);
}
$r5 = $auth->login('bob@example.com', 'WrongPass1', '10.0.0.5', $t0 + 5);
ok('5th failed attempt triggers lockout', !$r5['ok'] && str_contains((string) ((isset($r5['error']) ? $r5['error'] : '')), '15 นาที'));

// Correct password still blocked during lockout window
$rLocked = $auth->login('bob@example.com', 'Secret123', '10.0.0.6', $t0 + 60);
ok('correct password blocked while locked', !$rLocked['ok']);

// After lockout expires, a single wrong attempt must NOT immediately re-lock (resets counter)
$rWrongAfterExpiry = $auth->login('bob@example.com', 'WrongPass1', '10.0.0.7', $t0 + 910);
ok('1st wrong attempt after lockout expiry does not immediately re-lock', !$rWrongAfterExpiry['ok'] && !str_contains((string) ((isset($rWrongAfterExpiry['error']) ? $rWrongAfterExpiry['error'] : '')), 'ล็อก'));

// Unlocked after 15 minutes
$rUnlocked = $auth->login('bob@example.com', 'Secret123', '10.0.0.6', $t0 + 911);
ok('login succeeds after lockout expires', $rUnlocked['ok']);

// 5. Per-IP rate limit (15 attempts / 15 min)
$rlIp = '10.0.0.99';
for ($i = 0; $i < Auth::RATE_LIMIT_MAX; $i++) {
    $auth->login('nobody@example.com', 'WrongPass1', $rlIp, $t0 + $i);
}
$rRate = $auth->login('alice@example.com', 'Secret123', $rlIp, $t0 + 20);
ok('16th attempt from same IP is rate-limited', !$rRate['ok']);

// 6. Open-redirect protection
eq('safeRedirect allows relative path', Auth::safeRedirect('php/imports.php?view=1'), 'php/imports.php?view=1');
eq('safeRedirect rejects https://', Auth::safeRedirect('https://evil.com/phish'), 'index.php');
eq('safeRedirect rejects protocol-relative //', Auth::safeRedirect('//evil.com'), 'index.php');
eq('safeRedirect rejects javascript:', Auth::safeRedirect('javascript:alert(1)'), 'index.php');
eq('safeRedirect rejects CRLF injection', Auth::safeRedirect("index.php\r\nSet-Cookie: a=1"), 'index.php');

// 7. CSRF verification
$tok = Auth::csrf();
ok('valid CSRF passes', Auth::verifyCsrf($tok));
ok('invalid CSRF fails', !Auth::verifyCsrf('bad-token'));

// 8. Profile update, password change, user listing & handle
$users = $auth->listUsers();
eq('listUsers returns 2 users', count($users), 2);
$alice = $users[0]['email'] === 'alice@example.com' ? $users[0] : $users[1];
eq('userHandle uses email local-part', Auth::userHandle($alice), '@alice');

$rDupEmail = $auth->updateProfile((string) $alice['id'], 'Alice Updated', 'bob@example.com');
ok('updateProfile rejects email used by another user', !$rDupEmail['ok']);
$rProfOk = $auth->updateProfile((string) $alice['id'], 'Alice Updated', 'alice.new@example.com');
ok('updateProfile succeeds with valid name & unique email', $rProfOk['ok']);

$rPwWrong = $auth->changePassword((string) $alice['id'], 'WrongOld1', 'NewPass123', 'NewPass123');
ok('changePassword rejects wrong current password', !$rPwWrong['ok']);
$rPwWeak = $auth->changePassword((string) $alice['id'], 'Secret123', 'weak', 'weak');
ok('changePassword rejects weak new password', !$rPwWeak['ok']);
$rPwOk = $auth->changePassword((string) $alice['id'], 'Secret123', 'NewPass123', 'NewPass123');
ok('changePassword succeeds with valid inputs', $rPwOk['ok']);
$rNewLogin = $auth->login('alice.new@example.com', 'NewPass123', '10.0.0.50', $t0 + 2000);
ok('login works with updated email and new password', $rNewLogin['ok']);

// Cleanup temp files
@unlink($tmpDir . '/rate.json');
@rmdir($tmpDir);

echo "\n=== {$pass} passed · {$fail} failed ===\n";
exit($fail > 0 ? 1 : 0);
