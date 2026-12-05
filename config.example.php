<?php
declare(strict_types=1);
const DB_HOST='localhost'; const DB_NAME='payroll_art'; const DB_USER='root'; const DB_PASS='';
const APP_NAME='Gaji ART'; const APP_TIMEZONE='Asia/Jakarta';
date_default_timezone_set(APP_TIMEZONE);
function db(): PDO { static $pdo=null; if($pdo instanceof PDO)return $pdo; $pdo=new PDO('mysql:host='.DB_HOST.';dbname='.DB_NAME.';charset=utf8mb4',DB_USER,DB_PASS,[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC,PDO::ATTR_EMULATE_PREPARES=>false]); return $pdo; }
if(session_status()!==PHP_SESSION_ACTIVE){session_name('GAJIART_SESS');session_set_cookie_params(['lifetime'=>0,'path'=>'/','secure'=>!empty($_SERVER['HTTPS']),'httponly'=>true,'samesite'=>'Lax']);session_start();}
