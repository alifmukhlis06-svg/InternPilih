<?php
require_once __DIR__ . '/config.php';
require_once __DIR__ . '/placement-deadlines.php';
requireAuth();
if ($_SERVER['REQUEST_METHOD'] !== 'GET') respond(['error'=>'Method not allowed'],405);
respond(placementSchedulePayload());
