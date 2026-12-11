<?php

declare(strict_types=1);

namespace App\Licensing;

use App\Models\License;
use App\Models\Site;
use RuntimeException;
use ZipArchive;

/**
 * Paczka instalacyjna SektorCMS dla witryny: aktualne pliki (wzorcowe archiwum z feer-web,
 * scripts/wecms-package.sh) + .env z kluczem licencji i adresem + instrukcja instalacji.
 */
final class PackageBuilder
{
    public function __construct(private readonly LicenseSigner $signer) {}

    public static function basePath(): string
    {
        return (string) config('licensing.package_path');
    }

    /** @return array{version: string, built: string, size: int}|null */
    public static function baseInfo(): ?array
    {
        $path = self::basePath();
        if (! is_file($path)) {
            return null;
        }

        $zip = new ZipArchive;
        $comment = $zip->open($path, ZipArchive::RDONLY) === true ? (string) $zip->getArchiveComment() : '';
        $zip->close();

        return [
            'version' => $comment !== '' ? $comment : 'SektorCMS',
            'built' => date('d.m.Y H:i', (int) filemtime($path)),
            'size' => (int) filesize($path),
        ];
    }

    /** Klucz, który trafi do paczki: najnowszy aktualny dla domeny witryny. */
    public static function licenseFor(Site $site): ?License
    {
        return License::where('domain', $site->domain)->orderByDesc('id')->get()
            ->first(fn (License $license) => $license->isCurrent());
    }

    /** Buduje paczkę w pliku tymczasowym i zwraca jego ścieżkę. */
    public function build(Site $site, ?License $license): string
    {
        $base = self::basePath();
        if (! is_file($base)) {
            throw new RuntimeException('Brak wzorcowej paczki SektorCMS ('.$base.'). Wgraj ją skryptem scripts/wecms-package.sh z feer-web.');
        }

        $target = tempnam(sys_get_temp_dir(), 'wecms-pkg');
        copy($base, $target);

        $zip = new ZipArchive;
        if ($zip->open($target) !== true) {
            throw new RuntimeException('Nie udało się otworzyć paczki SektorCMS.');
        }

        $root = $this->rootPrefix($zip);
        $example = $zip->getFromName($root.'.env.example');
        if ($example === false) {
            $zip->close();
            throw new RuntimeException('W paczce brakuje pliku .env.example.');
        }

        $zip->addFromString($root.'.env', $this->env($example, $site, $license));
        $zip->addFromString($root.'database/database.sqlite', '');
        $zip->addFromString($root.'INSTRUKCJA-INSTALACJI.txt', $this->instructions($site, $license, (string) $zip->getArchiveComment()));
        $zip->close();

        return $target;
    }

    public static function filename(Site $site): string
    {
        return 'wecms-'.preg_replace('/[^a-z0-9.-]+/', '-', strtolower($site->domain)).'-'.date('Ymd').'.zip';
    }

    private function rootPrefix(ZipArchive $zip): string
    {
        $first = (string) $zip->getNameIndex(0);
        $slash = strpos($first, '/');

        return $slash === false ? '' : substr($first, 0, $slash + 1);
    }

    private function env(string $example, Site $site, ?License $license): string
    {
        $values = [
            'APP_NAME' => '"'.str_replace('"', '', $site->name).'"',
            'APP_ENV' => 'production',
            'APP_KEY' => '',
            'APP_DEBUG' => 'false',
            'APP_URL' => 'https://'.$site->domain,
            'APP_LOCALE' => 'pl',
            'APP_FALLBACK_LOCALE' => 'pl',
            'DB_CONNECTION' => 'sqlite',
            'SESSION_DRIVER' => 'file',
            'QUEUE_CONNECTION' => 'sync',
            'CACHE_STORE' => 'file',
            'LICENSE_KEY' => $license?->license_key ?? '',
        ];

        foreach ($values as $key => $value) {
            $line = $key.'='.$value;
            $example = preg_match("/^{$key}=.*$/m", $example)
                ? preg_replace("/^{$key}=.*$/m", addcslashes($line, '\\$'), $example)
                : rtrim($example)."\n".$line."\n";
        }

        if ($this->signer->configured()) {
            $example = preg_replace('/^LICENSE_PUBLIC_KEY=.*$/m', '', $example);
            $example = rtrim($example)."\n".$this->signer->publicKeyEnvLine()."\n";
        }

        return $example;
    }

    private function instructions(Site $site, ?License $license, string $version): string
    {
        $edition = $license
            ? 'płatna ('.$license->editionLabel().', klucz ważny '.($license->expires_on ? 'do '.$license->expires_on->format('d.m.Y') : 'bezterminowo').')'
            : 'bezpłatna (bez klucza licencji)';

        return implode("\n", [
            'SektorCMS: instrukcja instalacji',
            '=============================',
            '',
            'Witryna:  '.$site->name,
            'Adres:    https://'.$site->domain,
            'Wersja:   '.$edition,
            'Paczka:   '.($version !== '' ? $version : 'SektorCMS').', wydana '.date('d.m.Y'),
            '',
            'Wymagania serwera',
            '-----------------',
            '- PHP 8.3 lub nowszy z rozszerzeniami: pdo, pdo_sqlite (albo pdo_mysql), openssl,',
            '  mbstring, tokenizer, xml, fileinfo, gd lub imagick, zip.',
            '- Baza: SQLite (gotowy pusty plik w paczce) albo MySQL/MariaDB.',
            '- Certyfikat SSL dla domeny '.$site->domain.'.',
            '',
            'Instalacja',
            '----------',
            '1. Rozpakuj archiwum na serwerze, na przykład do katalogu wecms/ obok public_html.',
            '2. Ustaw katalog główny domeny (document root) na wecms/public.',
            '   Jeśli hosting tego nie pozwala, zamień public_html na dowiązanie do wecms/public.',
            '3. Serwer WWW musi móc zapisywać w wecms/storage, wecms/bootstrap/cache,',
            '   wecms/database i w pliku wecms/.env.',
            '4. Jeśli hosting ustawia open_basedir, dopisz do niego cały katalog wecms/.',
            '5. Otwórz https://'.$site->domain.'/install i przejdź kreator:',
            $license
                ? '   wybierz wersję „Płatna”. Klucz licencji jest już w .env i kreator sam go wpisze.'
                : '   wybierz wersję „Bezpłatna”. Na płatną przejdziesz później, wpisując LICENSE_KEY w .env.',
            '   Kreator założy bazę, konto administratora i certyfikat do logowania pod /super.',
            '   Certyfikat pobierzesz tylko raz, na ostatnim ekranie.',
            '6. Po instalacji dodaj do crona zadanie uruchamiane co minutę:',
            '   php /ścieżka/do/wecms/artisan schedule:run',
            '',
            'Plik .env',
            '---------',
            'W .env są już adres witryny'.($license ? ', klucz licencji' : '').' i klucz publiczny do sprawdzania licencji.',
            'Nie udostępniaj tego pliku i nie dodawaj go do repozytorium.',
            'Ustawienia poczty (MAIL_*) dopisz po instalacji.',
            '',
            'Pomoc: helpdesk.feer.org.pl',
            '',
        ]);
    }
}
