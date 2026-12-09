<?php

require_once dirname(__DIR__, 2) . '/tests/bootstrap.php';

ini_set('session.use_strict_mode', '1');
session_save_path((string)getenv('SESSION_TEST_SAVE_PATH'));
session_name('VXPHPTESTSESSID');

class TrackingSessionHandler extends \SessionHandler
{
    public static bool $opened = false;

    public function open(string $path, string $name): bool
    {
        self::$opened = true;

        return parent::open($path, $name);
    }
}

if (($_GET['customHandler'] ?? null) === '1') {
    TrackingSessionHandler::$opened = false;
    session_set_save_handler(new TrackingSessionHandler(), false);
}

$storage = new vxPHP\Session\NativeSessionStorage();
$session = $storage->getSessionDataBag();
$action = $_GET['action'] ?? '';

if ($action === 'write') {
    $session->set('value', $_GET['value'] ?? null);
} elseif ($action === 'regenerate') {
    session_regenerate_id(true);
} elseif ($action === 'destroy') {
    $session->clear();
    session_destroy();
}

header('Content-Type: application/json');
echo json_encode([
    'id' => session_id(),
    'value' => $session->get('value'),
    'customHandlerOpened' => TrackingSessionHandler::$opened,
], JSON_THROW_ON_ERROR);