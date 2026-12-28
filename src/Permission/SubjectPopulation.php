<?php

declare(strict_types=1);

namespace Nexia\Permission;

/**
 * Subjects of an authorized action within its grant scope. The owning App verifies
 * the relationship and limits fields. Self can anchor a dedicated relationship
 * lookup without granting general access to related people's records.
 */
enum SubjectPopulation: string
{
    /** Internal wildcard used by protected and recovery grants. */
    public const ALL = 'all';

    case Self = 'self';
    case DirectReports = 'direct_reports';
    case LegalEntity = 'legal_entity';
    case OperatingUnit = 'operating_unit';
}
