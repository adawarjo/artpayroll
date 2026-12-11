<?php
require 'config.php';
// Hanya POST + token CSRF: link/gambar dari situs lain tidak bisa memaksa logout
if (!csrf_valid()) { header('Location: ' . (empty($_SESSION['user']) ? 'login.php' : 'index.php')); exit; }
lupakan_login();
session_destroy();
header('Location: login.php');
