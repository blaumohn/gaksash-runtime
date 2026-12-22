<?php

// Mehrfach geladen, wenn mehrere Tests je eine Kopie der Fixture aufbauen.
if (!class_exists(\Fixture\Probe\ProbeModule::class, false)) {
    require_once __DIR__ . '/php/ProbeModule.php';
}
