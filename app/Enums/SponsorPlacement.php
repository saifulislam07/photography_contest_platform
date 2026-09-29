<?php

namespace App\Enums;

/**
 * Where a sponsor is shown. Chosen per edition assignment, except the
 * sponsors page (every visible sponsor is listed there).
 */
enum SponsorPlacement: string
{
    case HomeStrip = 'home_strip';
    case Footer = 'footer';
    case CategoryPage = 'category_page';
    case PrizesPage = 'prizes_page';
    case ResultsPage = 'results_page';
    case Emails = 'emails';
    case SponsorsPage = 'sponsors_page';

    public function label(): string
    {
        return match ($this) {
            self::HomeStrip => 'Home page strip',
            self::Footer => 'Site footer',
            self::CategoryPage => 'Category pages',
            self::PrizesPage => 'Prizes page',
            self::ResultsPage => 'Results pages',
            self::Emails => 'Emails',
            self::SponsorsPage => 'Sponsors page',
        };
    }

    /**
     * Placements staff switch on per sponsor.
     *
     * @return list<self>
     */
    public static function selectable(): array
    {
        return [self::HomeStrip, self::Footer, self::CategoryPage, self::PrizesPage, self::ResultsPage, self::Emails];
    }
}
