<?php

namespace AdminPhp\Auth;

use BaconQrCode\Renderer\Image\SvgImageBackEnd;
use PragmaRX\Google2FAQRCode\Google2FA;
use SensitiveParameter;

/**
 * The codes of 6 digits an application such as 1Password or Google Authenticator makes every
 * 30 seconds from a secret shared with it.
 */
class Totp
{
    protected const PERIOD = 30;

    /** Codes accepted before and after the current one, for a clock slightly off. */
    protected const WINDOW = 1;

    protected Google2FA $google2fa;

    public function __construct()
    {
        // SVG whatever the server: with imagick, the package would otherwise draw a PNG.
        $this->google2fa = new Google2FA(null, new SvgImageBackEnd);
    }

    public function generateSecret(): string
    {
        return $this->google2fa->generateSecretKey(32);
    }

    /**
     * Number of the current period of 30 seconds.
     */
    public function currentStep(): int
    {
        return intdiv(now()->getTimestamp(), self::PERIOD);
    }

    public function code(#[SensitiveParameter] string $secret, int $step): string
    {
        return $this->google2fa->oathTotp($secret, $step);
    }

    /**
     * The period the code belongs to, null when it is wrong, or not newer than the last one accepted.
     */
    public function verify(#[SensitiveParameter] string $secret, #[SensitiveParameter] string $code, ?int $lastStep = null): ?int
    {
        // Given no last period, the package would answer true instead of the period.
        $step = $this->google2fa->verifyKeyNewer($secret, $code, $lastStep ?? 0, self::WINDOW, $this->currentStep());

        return is_int($step) ? $step : null;
    }

    /**
     * What the QR code holds: opened on a phone, it adds the account to its application.
     */
    public function uri(string $issuer, string $account, #[SensitiveParameter] string $secret): string
    {
        return $this->google2fa->getQRCodeUrl($issuer, $account, $secret);
    }

    /**
     * The QR code as the address of an image (a data: URL).
     */
    public function qrCode(string $issuer, string $account, #[SensitiveParameter] string $secret): string
    {
        return $this->google2fa->getQRCodeInline($issuer, $account, $secret);
    }
}
