<?php
require __DIR__.'/../src/bootstrap.php';
if (PHP_SAPI !== 'cli') exit;
$email=$argv[1]??''; $role=$argv[2]??'admin';
if (!filter_var($email,FILTER_VALIDATE_EMAIL) || !in_array($role,['admin','staff'],true)) exit("Usage: php scripts/create_user.php email admin|staff\n");
$password=getenv('NEW_USER_PASSWORD');
if (!$password || strlen($password)<12 || strlen($password)>72) exit("Set NEW_USER_PASSWORD (12–72 bytes) securely before running.\n");
db()->prepare('INSERT INTO users(email,password_hash,role) VALUES(?,?,?)')->execute([strtolower($email),password_hash($password,PASSWORD_DEFAULT),$role]);
echo "Account created.\n";
