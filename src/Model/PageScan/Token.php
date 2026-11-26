<?php
declare(strict_types=1);

namespace MeetMage\AccessibilityChecker\Model\PageScan;

use Magento\Framework\Encryption\EncryptorInterface;

/**
 * Signed, short-lived token that lets an admin run an axe-core scan on a storefront page.
 * Without a valid token the storefront never loads axe-core, so shoppers are not affected.
 */
class Token
{
    public const PARAM = 'mm_a11y_scan';
    private const LIFETIME = 3600;

    /**
     * @var EncryptorInterface
     */
    private EncryptorInterface $encryptor;

    /**
     * @param EncryptorInterface $encryptor
     */
    public function __construct(EncryptorInterface $encryptor)
    {
        $this->encryptor = $encryptor;
    }

    /**
     * Create a token: "<expiry>.<signature>".
     *
     * @param int|null $now
     * @return string
     */
    public function create(?int $now = null): string
    {
        $expires = ($now ?? time()) + self::LIFETIME;
        return $expires . '.' . $this->sign((string) $expires);
    }

    /**
     * Whether a token is genuine and not expired.
     *
     * @param string $token
     * @param int|null $now
     * @return bool
     */
    public function isValid(string $token, ?int $now = null): bool
    {
        if (!preg_match('/^(\d{9,11})\.([a-f0-9]{64})$/', $token, $m)) {
            return false;
        }
        if ((int) $m[1] < ($now ?? time())) {
            return false;
        }
        return hash_equals($this->sign($m[1]), $m[2]);
    }

    /**
     * HMAC keyed with the deployment's crypt key.
     *
     * @param string $value
     * @return string
     */
    private function sign(string $value): string
    {
        return substr((string) $this->encryptor->hash('meetmage_a11y|' . $value), 0, 64);
    }
}
