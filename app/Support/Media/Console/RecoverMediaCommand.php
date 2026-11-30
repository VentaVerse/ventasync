<?php

namespace App\Support\Media\Console;

use App\Support\Media\MediaLibrary;
use App\Support\Media\MediaMover;
use Illuminate\Console\Command;
use Throwable;

/**
 * Reverses every rename or move a request left unfinished, oldest first. Reversing is
 * right whether or not the database caught up, so it never guesses which side to finish.
 * A rename or move in progress holds the library lock, and then nothing is reversed.
 */
class RecoverMediaCommand extends Command
{
    protected $signature = 'media:recover';

    protected $description = 'Reverse every media rename or move that was left unfinished';

    public function handle(MediaMover $mover, MediaLibrary $library): int
    {
        if (! $library->installed()) {
            $this->error('The media table is missing: run the migrations first.');

            return self::FAILURE;
        }

        $plans = $mover->plans();
        if ($plans === []) {
            $this->line('No unfinished moves.');

            return self::SUCCESS;
        }

        $results = $mover->recover();
        if ($results === null) {
            $this->error('A rename or move is in progress, so nothing was reversed. Run this again when it finishes.');

            return self::FAILURE;
        }

        $failed = false;
        foreach ($results as $file => $result) {
            if ($result instanceof Throwable) {
                $failed = true;
                $this->error("{$file} could not be reversed: {$result->getMessage()}");
            } else {
                $this->line("Reversed {$result} moves from {$file}.");
            }
        }

        return $failed ? self::FAILURE : self::SUCCESS;
    }
}
