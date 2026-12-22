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
    case ManagingBooking = 'MANAGING_BOOKING';
    case ReschedulingService = 'RESCHEDULING_SERVICE';
    case ReschedulingDate = 'RESCHEDULING_DATE';
    case ReschedulingTime = 'RESCHEDULING_TIME';
    case ConfirmingCancel = 'CONFIRMING_CANCEL';
}
