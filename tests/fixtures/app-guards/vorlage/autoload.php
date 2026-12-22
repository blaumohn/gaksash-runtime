<?php

// Mehrfach geladen, wenn mehrere Tests je eine Kopie der Fixture aufbauen.
if (!class_exists(\Fixture\Guards\AngebotModule::class, false)) {
    require_once __DIR__ . '/php/AngebotModule.php';
}
