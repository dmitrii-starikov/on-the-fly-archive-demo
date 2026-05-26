<?php
declare(strict_types=1);

use App\Controllers\ArchiveController;
use Slim\Factory\AppFactory;

require __DIR__ . '/../vendor/autoload.php';

$app = AppFactory::create();
$app->addErrorMiddleware(true, true, true);

$controller = new ArchiveController();

// ── Manifest endpoints (return JSON describing what would be in the archive) ──
$app->get('/api/manifest/local',         [$controller, 'manifestLocal']);
$app->get('/api/manifest/remote',        [$controller, 'manifestRemote']);
$app->get('/api/manifest/mixed',         [$controller, 'manifestMixed']);

// ── Download endpoints (trigger mod_zip via X-Archive-Files header) ──────────
$app->get('/api/download/local',         [$controller, 'downloadLocal']);
$app->get('/api/download/remote',        [$controller, 'downloadRemote']);
$app->get('/api/download/mixed',         [$controller, 'downloadMixed']);

$app->run();
