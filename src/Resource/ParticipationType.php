<?php

declare(strict_types=1);

namespace PrashantDhungana\Fhir\Resource;

/**
 * Common codes from http://terminology.hl7.org/CodeSystem/v3-ParticipationType
 * used in Appointment.participant.type.
 */
final class ParticipationType
{
    public const SYSTEM = 'http://terminology.hl7.org/CodeSystem/v3-ParticipationType';

    /** Primary performer: the clinician mainly responsible. */
    public const PRIMARY_PERFORMER = 'PPRF';

    /** Secondary performer. */
    public const SECONDARY_PERFORMER = 'SPRF';

    /** Attender: another clinician taking part. */
    public const ATTENDER = 'ATND';

    /** Subject: usually the patient. */
    public const SUBJECT = 'SBJ';

    /** Location: where it happens (Location or HealthcareService). */
    public const LOCATION = 'LOC';

    /** Consultant. */
    public const CONSULTANT = 'CON';

    /** Referrer. */
    public const REFERRER = 'REF';

    /** Translator / interpreter. */
    public const TRANSLATOR = 'TRANS';
}
