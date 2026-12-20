<?php

namespace App\Enums;

enum BotStep: string
{
    case Idle = 'IDLE';
    case SelectingService = 'SELECTING_SERVICE';
    case SelectingDate = 'SELECTING_DATE';
    case SelectingTime = 'SELECTING_TIME';
    case ConfirmingBooking = 'CONFIRMING_BOOKING';
    case EnteringName = 'ENTERING_NAME';
}
