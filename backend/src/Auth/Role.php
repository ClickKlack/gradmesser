<?php

declare(strict_types=1);

namespace Gradmesser\Auth;

enum Role: string
{
    case Recorder = 'recorder';
    case Admin = 'admin';
}
