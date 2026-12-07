<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\Setting;

class DisposableEmailService
{
    /**
     * Comprehensive list of known temporary and disposable email domains.
     *
     * @var array<int, string>
     */
    protected const BUILTIN_DISPOSABLE = [
        'mailinator.com', 'tempmail.com', 'temp-mail.org', 'temp-mail.io', '10minutemail.com',
        '10minutemail.net', 'guerrillamail.com', 'guerrillamailblock.com', 'guerrillamail.biz',
        'guerrillamail.de', 'guerrillamail.net', 'guerrillamail.org', 'grr.la', 'spam4.me',
        'yopmail.com', 'yopmail.net', 'yopmail.fr', 'trashmail.com', 'trashmail.net', 'trashmail.me',
        'sharklasers.com', 'getnada.com', 'dispostable.com', 'fakemailgenerator.com',
        'crazymailing.com', 'mytemp.email', 'emailondeck.com', 'burnermail.io', 'inboxkitten.com',
        'mohmal.com', 'nada.ltd', 'generator.email', 'throwawaymail.com', 'getairmail.com',
        'maildrop.cc', 'mailcatch.com', 'incognitomail.org', 'tempinbox.com', 'spamgourmet.com',
        'discard.email', 'spambog.com', 'spambog.de', 'spambog.ru', 'tempr.email', 'discardmail.com',
        'discardmail.de', 'trash-mail.at', 'trashmail.at', 'trashmail.io', 'wegwerfmail.de',
        'wegwerfmail.net', 'wegwerfmail.org', 'kasmail.com', 'jetable.org', 'meltmail.com',
        'safetymail.info', 'filzmail.com', 'dropmail.me', '10mail.org', 'tempail.com',
        'anonbox.net', 'antichef.com', 'antichef.net', 'binkmail.com', 'bobmail.info',
        'chacuo.net', 'cool.fr.nf', 'courriel.fr.nf', 'cust.in', 'dayrep.com', 'deadaddress.com',
        'deadfake.cf', 'deadfake.ga', 'deadfake.gq', 'deadfake.ml', 'deadfake.tk', 'despam.it',
        'devnullmail.com', 'dfgh.net', 'disposable.com', 'disposableaddresses.com',
        'disposableinbox.com', 'disposeamail.com', 'disposemail.com', 'dispostable.org',
        'drdrb.net', 'dump-email.info', 'dumpermail.com', 'dumpmail.de', 'e4ward.com',
        'easytrashmail.com', 'email-temp.com', 'email60.com', 'emaildienst.de', 'emailfreedom.ml',
        'emailmiser.com', 'emailsensei.com', 'emailtemporaneo.com', 'emailtemporaneo.net',
        'emailtemporar.ro', 'emailthe.net', 'emailwarden.com', 'ephemail.net', 'esbano-ru.com',
        'etranquil.com', 'etranquil.net', 'etranquil.org', 'evade.im', 'evade.me', 'evade.net',
        'evade.org', 'exitmail.com', 'exitmail.net', 'exitmail.org', 'extramail.biz',
        'eyepaste.com', 'fake-box.com', 'fakeinbox.com', 'fakeinformation.com', 'fakemail.co',
        'fakemail.fr', 'fakemail.io', 'fakemail.net', 'fastcheetah.com', 'fastmailforyou.com',
        'fasttrashmail.com', 'frapmail.com', 'front14.org', 'fudgefactory.org', 'gawab.com',
        'get10minutemail.com', 'getnada.cc', 'ghosttexter.de', 'giantmail.de', 'gishpuppy.com',
        'glammail.net', 'gmial.com', 'goatmail.uk', 'greensloth.com', 'guerillamail.biz',
        'guerillamail.com', 'guerillamail.de', 'guerillamail.net', 'guerillamail.org',
        'gustr.com', 'harakirimail.com', 'hidemail.de', 'hmsdrb.com', 'hochsitze.com',
        'hotpop.com', 'hulapla.de', 'humanoid.net', 'ibunny.net', 'inb0x.me', 'inboxclean.com',
        'inboxclean.org', 'inboxproxy.com', 'instantemailaddress.com', 'instantmail.biz',
        'instantmail.org', 'ipoo.org', 'ironmail.com', 'ispeasy.com', 'ispeasy.net',
        'itsspeasy.com', 'itsspeasy.net', 'jetable.com', 'jetable.net', 'ji5.de', 'jopmail.com',
        'junk1e.com', 'junkmail.com', 'junkmail.im', 'keepmymail.com', 'klzlk.com', 'koszmail.pl',
        'kurzepost.de', 'lifebyfood.com', 'link2mail.net', 'litedrop.com', 'lookugly.com',
        'lortemail.dk', 'm-mail.biz', 'mail-fake.com', 'mail-temporaire.fr', 'mail.by',
        'mail.misterpinball.de', 'mail1a.de', 'mail2rss.org', 'mail333.com', 'mailbidon.com',
        'mailblocks.com', 'mailcatch.net', 'maildrop.cf', 'maildrop.ga', 'maildrop.gq',
        'maildrop.ml', 'maildrop.tk', 'maileater.com', 'mailed.ro', 'mailexpire.com',
        'mailforspam.com', 'mailhazard.com', 'mailhazard.net', 'mailhazard.org', 'mailimate.com',
        'mailin8r.com', 'mailinater.com', 'mailinator.net', 'mailinator.org', 'mailinator2.com',
        'mailincubator.com', 'mailislem.com', 'mailme.ir', 'mailmohmal.com', 'mailmup.com',
        'mailnesia.com', 'mailnull.com', 'mailorg.org', 'mailpass.net', 'mailquack.com',
        'mailscrap.com', 'mailshell.com', 'mailsiphon.com', 'mailslite.com', 'mailtemporaire.com',
        'mailtemporaire.fr', 'mailtothis.com', 'mailtrash.net', 'mailzilla.org', 'makememail.com',
        'manymail.co.uk', 'maxmail.pl', 'megamail.pt', 'meltmail.net', 'misterpinball.de',
        'mohmal.in', 'mohmal.tech', 'mohmal.im', 'moth.mx', 'my10minutemail.com',
        'mycleaninbox.net', 'myemail.net.pl', 'mytrashmail.com', 'neomailbox.com', 'neomailbox.net',
        'netmails.net', 'newemail.me', 'nexusmail.net', 'nobulk.com', 'noclickemail.com',
        'nospam.ze.cx', 'nospam4.us', 'nospamfor.us', 'nospammail.net', 'notsharingmy.info',
        'nowmymail.com', 'nwldx.com', 'objectmail.com', 'oepfa.com', 'oneoffmail.com',
        'onewaymail.com', 'online.ms', 'opayq.com', 'ourproject.org', 'pookmail.com',
        'proxymail.eu', 'pub.ipoo.org', 'quickinbox.com', 'rcpt.at', 'reallymymail.com',
        'recode.me', 'regbypass.com', 'rmqkr.net', 'safetymail.cc', 'sandcat.net',
        'saynotospams.com', 'schmeissweg.de', 'secmail.pro', 'sendspamhere.com', 'sharklasers.com',
        'shiftmail.com', 'shortmail.net', 'sibmail.com', 'sinnlos-mail.de', 'slaskpost.se',
        'slipry.net', 'slopsbox.com', 'smashmail.de', 'sofort-mail.de', 'sogetthis.com',
        'soodonims.com', 'spambob.com', 'spambob.net', 'spambob.org', 'spambox.info',
        'spambox.us', 'spamcan.org', 'spamcon.org', 'spamcorptastic.com', 'spamcowboy.com',
        'spamcowboy.net', 'spamcowboy.org', 'spamday.com', 'spameater.org', 'spamex.com',
        'spamfree24.de', 'spamfree24.eu', 'spamfree24.info', 'spamfree24.net', 'spamfree24.org',
        'spamgoes.com', 'spamhole.com', 'spamify.com', 'spaminator.de', 'spamkill.info',
        'spammotel.com', 'spamoff.de', 'spampal.net', 'spamprivat.de', 'spamsource.com',
        'spamspot.com', 'spamstack.net', 'spamstop.de', 'spamtrap.ro', 'spamtroll.net',
        'speed.1s.fr', 'spoofmail.de', 'squizzy.de', 'ssl.trashmail.net', 'superrito.com',
        'tafmail.com', 'teewars.org', 'teleworm.us', 'temp-mail.ru', 'tempemail.biz',
        'tempemail.co.za', 'tempemail.com', 'tempemail.de', 'tempemail.es', 'tempemail.net',
        'tempemail.pro', 'tempinbox.co.uk', 'tempmail.altmails.com', 'tempmail.co',
        'tempmail.co.uk', 'tempmail.de', 'tempmail.eu', 'tempmail.fr', 'tempmail.it',
        'tempmail.net', 'tempmail.ninja', 'tempmail.pro', 'tempmail.us', 'tempmail2.com',
        'tempmailaddress.com', 'tempmailgen.com', 'tempmaildisposable.com', 'tempmailer.com',
        'tempmailer.de', 'tempmailer.net', 'tempomail.fr', 'temporarily.de', 'temporaryemail.net',
        'temporaryforwarding.com', 'temporaryinbox.com', 'temporarymail.com', 'temporarymail.net',
        'tempr.email', 'thecloudcomputer.com', 'throwawayemailaddress.com', 'throwawaymail.org',
        'tittbit.in', 'tmail.ws', 'tmailor.com', 'trash-mail.at', 'trash-mail.com',
        'trash-mail.de', 'trash-me.com', 'trashcanmail.com', 'trashmailer.com', 'trashymail.com',
        'tuamaea.com', 'twinmail.de', 'tyldd.com', 'uggsrock.com', 'universal-email.com',
        'upoc.com', 'validmail.de', 'vanishmail.com', 'vefsida.com', 'veryrealemail.com',
        'vidave.com', 'vmani.com', 'volkers-streichelwiese.de', 'vomoto.com', 'vuboc.com',
        'wagingpeace.org', 'walala.org', 'walkerart.org', 'war-on-terror.org', 'webemail.de',
        'weedmail.com', 'wegwerfadresse.de', 'wegwerfemail.com', 'wegwerfemail.de',
        'wegwerfmail.de', 'wegwerfmail.net', 'wegwerfmail.org', 'wetrainbayarea.org',
        'wetrainbayarea.org', 'wh4f.org', 'whyspam.me', 'willhackforfood.biz', 'willselfdestruct.com',
        'winemaven.in', 'wmail.cf', 'wolfshead.org', 'worldwidewebservice.de', 'wp-inbox.com',
        'wr.mohmal.im', 'wrongmail.com', 'wuzup.net', 'wuzupmail.net', 'x.mohmal.im',
        'x0.no', 'xagloo.com', 'xemail.be', 'xent.com', 'xmaily.com', 'xoxy.net',
        'yapped.net', 'ye.vc', 'yert.org', 'yopmail.fr', 'yopmail.net', 'yopmail.org',
        'ypmail.webcam', 'yt.mohmal.im', 'ytpost.com', 'zackmail.com', 'zehnminutenmail.de',
        'zippymail.info', 'zoemail.com', 'zoemail.net', 'zoemail.org', 'zomg.info'
    ];

    public function isBlocked(string $email): bool
    {
        if (!(bool) Setting::getBool('block_disposable_emails', true)) {
            return false;
        }

        $domain = $this->extractDomain($email);
        if ($domain === '') {
            return false;
        }

        if (in_array($domain, self::BUILTIN_DISPOSABLE, true)) {
            return true;
        }

        $custom = $this->customBlockedDomains();
        return in_array($domain, $custom, true);
    }

    public function extractDomain(string $email): string
    {
        $domain = strtolower((string) substr(strrchr(trim($email), '@') ?: '', 1));
        return trim($domain);
    }

    /**
     * @return array<int, string>
     */
    public function customBlockedDomains(): array
    {
        $raw = (string) Setting::getValue('blocked_email_domains', '');
        if (trim($raw) === '') {
            return [];
        }

        return array_values(array_filter(array_map(
            static fn (string $d): string => strtolower(trim($d)),
            preg_split('/[\r\n,]+/', $raw) ?: []
        )));
    }
}
