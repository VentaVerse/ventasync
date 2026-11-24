<?php

namespace App\Channels\GroupMove;

interface ProvidesGroupMove
{
    public static function groupMove(): GroupMoveChannel;
}
