<?php

namespace App\Domain\Messaging\Enums;

enum AutoRuleCondition: string
{
    case MissMeal = 'miss_meal';
    case NoLog = 'no_log';
    case NoLogStreak = 'no_log_streak';
    case AllMeals = 'all_meals';
    case StartDay = 'start_day';
    case EndBefore = 'end_before';
    case AfterEnd = 'after_end';
    case OverCap = 'over_cap';
}
