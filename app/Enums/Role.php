<?php

namespace App\Enums;

enum Role: string
{
    case SuperAdmin = 'super-admin';
    case ContestManager = 'contest-manager';
    case Finance = 'finance';
    case Support = 'support';
    case Judge = 'judge';
    case SponsorViewer = 'sponsor-viewer';
    case Photographer = 'photographer';
    // Promotes the contest with a personal landing page (Phase 24); also a photographer.
    case Ambassador = 'ambassador';

    /**
     * Roles that may enter the admin panel.
     *
     * @return list<self>
     */
    public static function staff(): array
    {
        return [self::SuperAdmin, self::ContestManager, self::Finance, self::Support];
    }

    /**
     * Roles that must have two-factor authentication enabled.
     *
     * @return list<self>
     */
    public static function requiringTwoFactor(): array
    {
        return [...self::staff(), self::Judge];
    }

    /**
     * @param  list<self>  $roles
     * @return list<string>
     */
    public static function values(array $roles): array
    {
        return array_map(fn (self $role) => $role->value, $roles);
    }

    public function label(): string
    {
        return match ($this) {
            self::SuperAdmin => 'Super admin',
            self::ContestManager => 'Contest manager',
            self::Finance => 'Finance',
            self::Support => 'Support',
            self::Judge => 'Judge',
            self::SponsorViewer => 'Sponsor viewer',
            self::Photographer => 'Photographer',
            self::Ambassador => 'Ambassador',
        };
    }
}
