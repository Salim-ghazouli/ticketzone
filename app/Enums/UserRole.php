<?php
// app/Enums/UserRole.php

declare(strict_types=1);

namespace App\Enums;

enum UserRole: string
{
    case Customer = 'customer';
    case Organizer = 'organizer';
    case VenueOwner = 'venue_owner';
    case GateStaff = 'gate_staff';
    case PaymentAgent = 'payment_agent';
    case Admin = 'admin';
}
