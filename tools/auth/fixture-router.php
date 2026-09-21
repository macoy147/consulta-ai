<?php
if (PHP_SAPI !== 'cli-server') throw new RuntimeException('Local fixture server only.');
$app = require __DIR__.'/fixture-bootstrap.php';
$public = realpath(dirname(__DIR__, 2).'/public');
$uri = rawurldecode(parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH) ?: '/');
$file = realpath($public.$uri);
if ($uri !== '/' && $file && str_starts_with($file, $public.DIRECTORY_SEPARATOR) && is_file($file) && strtolower(pathinfo($file, PATHINFO_EXTENSION)) !== 'php') return false;
$app->handleRequest(Illuminate\Http\Request::capture());
