<?php
require_once dirname(__DIR__).'/config/bootstrap.php';
if($_SERVER['REQUEST_METHOD']!=='POST')fail('Only POST is allowed',405);$u=authUser();preg_match('/^Bearer\s+(.+)$/i',getAuthorizationHeader(),$m);$pdo->prepare('DELETE FROM api_sessions WHERE token_hash=?')->execute([hash('sha256',$m[1]??'')]);ok(null,'Signed out');
