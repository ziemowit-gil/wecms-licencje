<?php

namespace App\Console\Commands;

use App\Hub\Ksef\Ksef;
use DOMDocument;
use Illuminate\Console\Command;
use RuntimeException;

/**
 * Tylko środowisko TESTOWE KSeF: tworzy samopodpisany certyfikat pieczęci dla podanego (albo losowego) NIP,
 * uwierzytelnia się podpisem XAdES i generuje token KSeF z uprawnieniem do wystawiania faktur.
 * Token trafia do pliku (nie na ekran) — do sprawdzenia integracji przed użyciem prawdziwego tokena.
 */
class KsefTestToken extends Command
{
    protected $signature = 'hub:ksef-test-token {--nip= : NIP testowy (domyślnie losowy)} {--out= : plik na token}';

    protected $description = 'Środowisko testowe KSeF: token KSeF dla testowego NIP (certyfikat samopodpisany + XAdES)';

    private const DS = 'http://www.w3.org/2000/09/xmldsig#';

    private const XADES = 'http://uri.etsi.org/01903/v1.3.2#';

    private const C14N = 'http://www.w3.org/2001/10/xml-exc-c14n#';

    private const SHA256 = 'http://www.w3.org/2001/04/xmlenc#sha256';

    public function handle(): int
    {
        if (Ksef::env() !== 'test') {
            $this->error('To polecenie działa tylko dla KSEF_ENV=test.');

            return self::FAILURE;
        }
        $nip = $this->option('nip') ?: self::randomNip();
        $out = $this->option('out') ?: storage_path('app/private/ksef-test-token.txt');

        $key = openssl_pkey_new(['private_key_bits' => 2048, 'private_key_type' => OPENSSL_KEYTYPE_RSA]);
        $csr = openssl_csr_new(['countryName' => 'PL', 'organizationName' => 'SektorCMS test', 'organizationIdentifier' => 'VATPL-'.$nip, 'commonName' => 'SektorCMS test'], $key, ['digest_alg' => 'sha256']);
        $cert = openssl_csr_sign($csr, null, $key, 30, ['digest_alg' => 'sha256'], random_int(1, PHP_INT_MAX));
        openssl_x509_export($cert, $certPem);

        $client = new Ksef;
        $challenge = $client->http()->post('auth/challenge');
        if (! $challenge->successful()) {
            throw new RuntimeException('Challenge: '.$challenge->status().' '.$challenge->body());
        }

        $xml = '<?xml version="1.0" encoding="utf-8"?><AuthTokenRequest xmlns="http://ksef.mf.gov.pl/auth/token/2.0">'
            .'<Challenge>'.$challenge->json('challenge').'</Challenge><ContextIdentifier><Nip>'.$nip.'</Nip></ContextIdentifier>'
            .'<SubjectIdentifierType>certificateSubject</SubjectIdentifierType></AuthTokenRequest>';
        $signed = $this->sign($xml, $certPem, $key);

        $init = $client->http()->withBody($signed, 'application/xml')->post('auth/xades-signature?verifyCertificateChain=false');
        if (! $init->successful()) {
            throw new RuntimeException('XAdES: '.$init->status().' '.$init->body());
        }
        $access = $client->finishAuth($init);

        $token = $client->http()->withToken($access)->post('tokens', ['permissions' => ['InvoiceWrite', 'InvoiceRead'], 'description' => 'SektorCMS test integracji']);
        if (! $token->successful()) {
            throw new RuntimeException('Token: '.$token->status().' '.$token->body());
        }
        for ($i = 0; $i < 15; $i++) {
            $status = $client->http()->withToken($access)->get('tokens/'.$token->json('referenceNumber'));
            if ($status->json('status') === 'Active') {
                break;
            }
            sleep(2);
        }

        file_put_contents($out, $token->json('token'));
        @chmod($out, 0600);
        $this->info("NIP testowy: {$nip}. Token KSeF (stan: ".($status->json('status') ?? '?').") zapisany w {$out}.");

        return self::SUCCESS;
    }

    /** Podpis XAdES-BES (enveloped, exc-c14n, RSA-SHA256), jak w kliencie KSeF MF. */
    private function sign(string $xml, string $certPem, $key): string
    {
        $doc = new DOMDocument;
        $doc->preserveWhiteSpace = true;
        $doc->loadXML($xml);
        $rootDigest = base64_encode(hash('sha256', $doc->documentElement->C14N(true, false), true));

        $der = base64_decode(preg_replace('/-----[^-]+-----|\s/', '', $certPem));
        $info = openssl_x509_parse($certPem);
        $issuer = collect($info['issuer'])->map(fn ($v, $k) => ($k === 'organizationIdentifier' ? '2.5.4.97' : $k).'='.$v)->reverse()->implode(', ');

        $sig = $doc->createElementNS(self::DS, 'ds:Signature');
        $sig->setAttribute('Id', 'Signature');
        $doc->documentElement->appendChild($sig);
        $signedInfo = $this->el($sig, 'ds:SignedInfo');
        $this->el($signedInfo, 'ds:CanonicalizationMethod')->setAttribute('Algorithm', self::C14N);
        $this->el($signedInfo, 'ds:SignatureMethod')->setAttribute('Algorithm', 'http://www.w3.org/2001/04/xmldsig-more#rsa-sha256');

        $ref = $this->el($signedInfo, 'ds:Reference');
        $ref->setAttribute('URI', '');
        $tr = $this->el($ref, 'ds:Transforms');
        $this->el($tr, 'ds:Transform')->setAttribute('Algorithm', 'http://www.w3.org/2000/09/xmldsig#enveloped-signature');
        $this->el($tr, 'ds:Transform')->setAttribute('Algorithm', self::C14N);
        $this->el($ref, 'ds:DigestMethod')->setAttribute('Algorithm', self::SHA256);
        $this->el($ref, 'ds:DigestValue', $rootDigest);

        $ref2 = $this->el($signedInfo, 'ds:Reference');
        $ref2->setAttribute('Type', 'http://uri.etsi.org/01903#SignedProperties');
        $ref2->setAttribute('URI', '#SignedProperties');
        $this->el($this->el($ref2, 'ds:Transforms'), 'ds:Transform')->setAttribute('Algorithm', self::C14N);
        $this->el($ref2, 'ds:DigestMethod')->setAttribute('Algorithm', self::SHA256);
        $propsDigest = $this->el($ref2, 'ds:DigestValue');

        $sigValue = $this->el($sig, 'ds:SignatureValue');
        $this->el($this->el($this->el($sig, 'ds:KeyInfo'), 'ds:X509Data'), 'ds:X509Certificate', base64_encode($der));

        $qp = $doc->createElementNS(self::XADES, 'xades:QualifyingProperties');
        $qp->setAttribute('Target', '#Signature');
        $this->el($sig, 'ds:Object')->appendChild($qp);
        $sp = $this->el($qp, 'xades:SignedProperties', null, self::XADES);
        $sp->setAttribute('Id', 'SignedProperties');
        $sp->setIdAttribute('Id', true);
        $ssp = $this->el($sp, 'xades:SignedSignatureProperties', null, self::XADES);
        $this->el($ssp, 'xades:SigningTime', now()->subMinute()->utc()->format('Y-m-d\TH:i:s\Z'), self::XADES);
        $c = $this->el($this->el($ssp, 'xades:SigningCertificate', null, self::XADES), 'xades:Cert', null, self::XADES);
        $cd = $this->el($c, 'xades:CertDigest', null, self::XADES);
        $this->el($cd, 'ds:DigestMethod')->setAttribute('Algorithm', self::SHA256);
        $this->el($cd, 'ds:DigestValue', base64_encode(hash('sha256', $der, true)));
        $is = $this->el($c, 'xades:IssuerSerial', null, self::XADES);
        $this->el($is, 'ds:X509IssuerName', $issuer);
        $this->el($is, 'ds:X509SerialNumber', (string) $info['serialNumber']);

        $propsDigest->appendChild($doc->createTextNode(base64_encode(hash('sha256', $sp->C14N(true, false), true))));
        openssl_sign($signedInfo->C14N(true, false), $signature, $key, OPENSSL_ALGO_SHA256);
        $sigValue->appendChild($doc->createTextNode(base64_encode($signature)));

        return $doc->saveXML();
    }

    private function el(\DOMElement $parent, string $name, ?string $text = null, string $ns = self::DS): \DOMElement
    {
        $el = $parent->ownerDocument->createElementNS($ns, $name);
        if ($text !== null) {
            $el->appendChild($parent->ownerDocument->createTextNode($text));
        }
        $parent->appendChild($el);

        return $el;
    }

    /** Losowy NIP z poprawną cyfrą kontrolną. */
    public static function randomNip(): string
    {
        $w = [6, 5, 7, 2, 3, 4, 5, 6, 7];
        do {
            $d = array_map(fn () => random_int(0, 9), range(1, 9));
            $d[0] = random_int(1, 9);
            $sum = array_sum(array_map(fn ($x, $y) => $x * $y, $d, $w)) % 11;
        } while ($sum === 10);

        return implode('', $d).$sum;
    }
}
