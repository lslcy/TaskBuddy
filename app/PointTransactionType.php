<?php

namespace App;

enum PointTransactionType: string
{
    case Earned = 'earned';
    case Redeemed = 'redeemed';
}
