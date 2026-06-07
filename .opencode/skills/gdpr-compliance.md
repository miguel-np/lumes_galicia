# GDPR Compliance Skill — Lume Galicia

## Context

Lume Galicia operates under the **GDPR (Reglamento General de Protección de Datos)** as an EU-based platform processing personal data of Spanish citizens. Every feature, database change, and code review must consider GDPR implications. The platform's privacy-first architecture is a core requirement from the Red Cross (Cruz Roja).

---

## Identity Separation (Critical Rule)

The most important GDPR architectural decision is the **separation of identity from audit events**. Never, under any circumstances, store a `user_id` directly in an audit event table.

```php
// ❌ NEVER do this
#[ORM\Table(name: 'audit_event')]
class AuditEvent
{
    #[ORM\Column(type: 'uuid')]
    private UuidV7 $userId; // DIRECT IDENTIFIER — GDPR violation!
}

// ✅ ALWAYS do this
#[ORM\Table(name: 'audit_event')]
class AuditEvent
{
    // No user_id field at all

    #[ORM\OneToOne(targetEntity: AuditIdentity::class)]
    private AuditIdentity $identity; // Pseudonymous reference
}

#[ORM\Table(name: 'audit_identity')]
class AuditIdentity
{
    #[ORM\Id]
    #[ORM\Column(type: 'uuid')]
    private UuidV7 $id;

    #[ORM\Column(type: 'uuid')]
    private UuidV7 $userId; // Only in this separated entity

    #[ORM\Column(type: 'text', nullable: true)]
    private ?string $pseudonym;
}
```

**Why:** This allows right-to-erasure — when a user requests deletion, only the `AuditIdentity` row is removed. The `AuditEvent` remains (for legal retention obligations) but is fully pseudonymized. This is the standard pattern recommended by AEPD (Agencia Española de Protección de Datos).

## Handling PII (Personally Identifiable Information)

**PII includes:** email, name, phone number, GPS coordinates (with timestamps that can identify a person's location patterns), IP addresses, and uploaded photos (especially those with faces or identifiable context).

```php
// In services that handle PII:

declare(strict_types=1);

namespace App\Service\Privacy;

final readonly class PiiHandler
{
    public function pseudonymize(User $user): string
    {
        // Generate a stable pseudonym that can't be reversed to the user
        return hash_hmac('sha256', $user->getId()->toRfc4122(), $this->piiSecret);
    }

    public function anonymizeLocation(float $lat, float $lon, int $precision = 3): array
    {
        // Reduce GPS precision to protect privacy at zoomed-out map views
        return [
            round($lat, $precision),
            round($lon, $precision),
        ];
    }
}
```

## Right to Erasure (Derecho de Supresión)

When a user exercises their right to erasure under GDPR Article 17:

1. **Delete `AuditIdentity` row** — severs the link between audit events and the user.
2. **Delete `User` entity** and all directly owned data (profile, preferences).
3. **Anonymize `CitizenReport` author** — set reporter to `null` or a special "deleted_user" placeholder.
4. **Delete uploaded photos** from S3 (both processed and original).
5. **Retain `AuditEvent` rows** — they are now pseudonymized (no user link exists) and legally required for compliance audits.
6. Log a final audit event (without identity): `ErasedDataEvent` with the deletion timestamp and reason.

```php
// Erasure service pattern
#[AsMessageHandler]
final class ErasureRequestHandler
{
    public function __invoke(ErasureRequestMessage $message): void
    {
        $this->auditIdentityRepo->deleteByUser($message->userId);
        $this->userRepo->delete($message->userId);
        $this->reportRepo->anonymizeAuthor($message->userId);
        $this->s3Service->deleteUserPhotos($message->userId);
        $this->auditLog->log(new ErasedDataEvent($message->erasureTimestamp));
    }
}
```

## Data Retention Policies

| Data Type              | Retention Period     | After Expiration        |
|------------------------|----------------------|-------------------------|
| Raw uploaded photos    | 72 hours             | Permanent deletion      |
| Processed (blurred) photos | 30 days          | Permanent deletion      |
| Audit events           | 5 years (legal req.) | Archived, then deleted  |
| User account           | Until erasure req.   | 30-day grace period     |
| Citizen reports        | 2 years              | Anonymized, then purged |
| Moderation decisions   | 2 years              | Deleted with report     |
| API access logs        | 90 days              | Rotated                  |

## Photo Anonymization Rules

Every citizen-submitted photo must pass through this pipeline before becoming publicly accessible:

1. **EXIF stripping** — Remove all metadata (GPS, camera model, timestamp). Use `exiftool` or PHP's `exif_read_data` + re-encode.
2. **Face detection + blurring** — AWS Rekognition `DetectFaces` → blur bounding boxes via GD/Imagick.
3. **SafeSearch filtering** — Google Vision SafeSearch (adult, violence, medical, racy). Reject if any category is LIKELY or VERY_LIKELY for adult/violence.
4. **Hive moderation** — Secondary NSFW check.
5. **Re-encode to WebP** — Standardize format, strip any remaining metadata.

The original (raw) image is stored in a private S3 bucket with a **72-hour TTL** using S3 lifecycle rules. Only the processed (blurred + WebP) version is stored in the public bucket.

## Audit Trail Requirements

Every state-changing operation must produce an `AuditEvent`:

```php
#[ORM\Entity]
class AuditEvent
{
    #[ORM\Column(type: 'string', length: 50)]
    private string $action; // e.g., 'report_created', 'report_approved', 'photo_uploaded'

    #[ORM\Column(type: 'json')]
    private array $context; // Action-specific metadata (no PII!)

    #[ORM\Column(type: 'string', length: 45, nullable: true)]
    private ?string $ipHash; // Hashed IP, not raw IP

    #[ORM\Column(type: 'datetime_immutable')]
    private \DateTimeImmutable $occurredAt;
}
```

**Audit event rules:**
- Never include `email`, `name`, `phone`, or raw `user_id` in context.
- Use hashed values for any transient identifiers (IP, session token).
- `action` must be a known value from `AuditAction` enum (not free text).

## GDPR Review Checklist

Before merging any PR that touches user data, confirm:

- [ ] No `user_id` column in any table other than `user` and `audit_identity`.
- [ ] All photo uploads strip EXIF before processing.
- [ ] New API responses do not leak PII (check serializer groups).
- [ ] New audit events use `AuditIdentity`, not direct user reference.
- [ ] Right-to-erasure procedure covers any new data types.
- [ ] Data retention policy is respected for any new stored data.
- [ ] Cookie usage is documented in the cookie policy (if frontend changes add cookies).
- [ ] Consent is obtained before any new data processing purpose.
