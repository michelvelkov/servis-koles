<?php

namespace App\Enums;

enum OrderStatus: string
{
    case Received = 'received';
    case AwaitingApproval = 'awaiting_approval';
    case InRepair = 'in_repair';
    case WaitingForPart = 'waiting_for_part';
    case Ready = 'ready';
    case HandedOver = 'handed_over';

    public function label(): string
    {
        return match ($this) {
            self::Received => 'Sprejeto',
            self::AwaitingApproval => 'Čaka na soglasje',
            self::InRepair => 'V popravilu',
            self::WaitingForPart => 'Čaka na del',
            self::Ready => 'Pripravljeno za prevzem',
            self::HandedOver => 'Izročeno',
        };
    }

    public function nextAction(string $role): string
    {
        $repair = $role === 'serviser';

        return match ($this) {
            self::Received => $repair ? 'Pripravi oceno' : 'Serviser pripravi oceno',
            self::AwaitingApproval => $repair ? 'Sprejem zabeleži odločitev' : 'Zabeleži odločitev stranke',
            self::InRepair => $repair ? 'Dokončaj popravilo' : 'Serviser dokonča popravilo',
            self::WaitingForPart => $repair ? 'Nadaljuj po dobavi dela' : 'Serviser nadaljuje po dobavi dela',
            self::Ready => $repair ? 'Sprejem zabeleži izročitev' : 'Zabeleži izročitev',
            self::HandedOver => 'Izročitev zaključena',
        };
    }

    public static function assignable(): array
    {
        return [self::Received, self::AwaitingApproval, self::InRepair, self::WaitingForPart];
    }

    public static function pickupReschedulable(): array
    {
        return [self::AwaitingApproval, self::InRepair, self::WaitingForPart, self::Ready];
    }
}
