<?php
declare(strict_types=1);

/**
 *	Nino
 *	mail-confirm-smoke.php	The kind \Nino\Mail::CONFIRM, the confirmation of a sign-up to the address the visitor gives: queue() takes it,
 *												stores it as a mail of the kind CLIENT, and holds it to two caps of its own - CONFIRM_NET_CAP an hour for the
 *												network of the client, then CONFIRM_TO_CAP an hour for the recipient over all networks - and not to the cap of
 *												the client, which neither counts it nor keeps it out, and to a share of the places of the visitors in the outbox
 *												(MailQueue::MAX_CONFIRM), over which it is 'full'. The caps are pinned by calls of the kernel and by requests
 *												of a site, six people behind one router signing up through a route of a fixture feature. The mails go to a
 *												transport of the test, and mail() is switched off.
 *
 *	Usage: php tests/mail-confirm-smoke.php
 */

// No mail leaves this machine from here: the transport of the suite takes every mail, and a suite that finds none ends before it sends one
require __DIR__. '/harness.php';

$appData = ninoSandbox( 'mail-confirm' );
$sandbox = ninoSandboxDir( $appData );
$_SERVER['REMOTE_ADDR'] = '127.0.0.1';

const NOW = 1900000000;
$appData['./nino/mail/now'] = NOW;

$taken = [];
\Nino\Callbacks::registerCallback( $appData, \Nino\Mail::TRANSPORT, static function( array &$appData, array &$mail ) use ( &$taken ): void {
	$taken[] = $mail;
	$mail['sent'] = true;
} );

if( count( array_filter( \Nino\Callbacks::registered( $appData, \Nino\Mail::TRANSPORT ) ) ) === 0 ) {
	echo "FAIL  - no test transport is registered: the suite ends before any mail is sent\n";
	exit( 1 );
}

check( 'the transport of the suite takes a mail before any other is sent: nothing of the suite goes to mail()', \Nino\Mail::send( $appData, 'probe@example.com', 'probe', 'probe', '' ) === true && count( $taken ) === 1 );
$taken = [];
ninoCountersReset( $appData );

$mail = static fn( int $i = 1 ): array => [ 'to' => 'person'. $i. '@example.com', 'subject' => 'Confirm '. $i, 'body' => '<p>Your link '. $i. '</p>', 'replyTo' => '' ];
$path = static fn( string $name ): string => \Nino\Filesystem::path( $appData, $name );
$waiting = static function() use ( $path ): array {
	clearstatcache();
	$state = \Nino\MailQueue::decode( (string) @file_get_contents( $path( \Nino\MailQueue::WAITING ) ) );
	return is_array( $state ) === true ? array_column( (array) ( $state['waiting'] ?? [] ), null, 'id' ) : [];
};
// The outbox holds MailQueue::MAX_CLIENT mails of visitors, as many as the cap of a network: a check past the cap empties the outbox first, as
// the delivery does, and keeps the counters
$empty = static function() use ( &$appData, $path ): void {
	@unlink( $path( \Nino\MailQueue::WAITING ) );
	@unlink( $path( \Nino\MailQueue::KEYS ) );
	unset( $appData['./nino/filesystem/cache'] );
};
$reset = static function() use ( &$appData, $path ): void {
	ninoCountersReset( $appData );
	@unlink( $path( \Nino\MailQueue::WAITING ) );
	@unlink( $path( \Nino\MailQueue::KEYS ) );
	unset( $appData['./nino/filesystem/cache'] );
};
$tries = static function( string $name, string $key ) use ( &$appData ): int {
	$entry = ninoCounter( $appData, $name )[ hash( 'sha256', \Nino\Http::clientBucket( $key ) ) ] ?? null;
	return $entry === null ? 0 : (int) $entry['tries'];
};
$toTries = static fn( string $address ): int => $tries( 'mailconfirm-to', $address );

echo "The caps of the kind\n";

// The outbox takes MailQueue::MAX_CONFIRM of the kind at once: the delivery empties it after each half of the sixty a network may ask for
$reset();
$answers = [];
$held = 0;

for( $i = 1; $i <= \Nino\Mail::CONFIRM_NET_CAP; $i++ ) {

	$answers[] = \Nino\Mail::queue( $appData, $mail( $i ), \Nino\Mail::CONFIRM );

	if( $i % \Nino\MailQueue::MAX_CONFIRM === 0 ) {
		$held += count( $waiting() );
		$empty();
	}
}

$answers[] = \Nino\Mail::queue( $appData, $mail( \Nino\Mail::CONFIRM_NET_CAP + 1 ), \Nino\Mail::CONFIRM );

check( 'the caps are the ones the manual names: 60 an hour for a network, 20 for a recipient', \Nino\Mail::CONFIRM_NET_CAP === 60 && \Nino\Mail::CONFIRM_TO_CAP === 20 );
check( 'sixty mails of the kind from one network are taken, each with an id, thirty waiting at once and the next thirty after the delivery', count( array_filter( array_slice( $answers, 0, 60 ) ) ) === 60 && $held === 60 );
check( 'the 61st from that network is refused as ratelimited, and rateLimited() says so', $answers[60] === '' && \Nino\Mail::queueRefused( $appData ) === 'ratelimited' && \Nino\Mail::rateLimited( $appData ) === true && $waiting() === [] );

// The two steps of a sign-up: thirty people behind one router each get the link, then the confirmation once they follow it - two mails of the kind
// to each address from one network, the sixty the network may ask for in an hour
$reset();
$_SERVER['REMOTE_ADDR'] = '192.0.2.40';
$links = [];
$confirmations = [];

for( $i = 1; $i <= 30; $i++ )
	$links[] = \Nino\Mail::queue( $appData, $mail( $i ), \Nino\Mail::CONFIRM );

$linksWaiting = count( $waiting() );
$empty();

for( $i = 1; $i <= 30; $i++ )
	$confirmations[] = \Nino\Mail::queue( $appData, [ 'subject' => 'Confirmed' ] + $mail( $i ), \Nino\Mail::CONFIRM );

check( 'thirty people of one network each get the link and then, after the delivery of the links, the confirmation: all sixty mails are taken', count( array_filter( $links ) ) === 30 && count( array_filter( $confirmations ) ) === 30 && $linksWaiting === 30 && count( $waiting() ) === 30 );
$empty();
check( '...and a 31st person of that network is refused the link as ratelimited', \Nino\Mail::queue( $appData, $mail( 31 ), \Nino\Mail::CONFIRM ) === '' && \Nino\Mail::queueRefused( $appData ) === 'ratelimited' && $waiting() === [] );
$_SERVER['REMOTE_ADDR'] = '127.0.0.1';

$reset();
$_SERVER['REMOTE_ADDR'] = '198.51.100.1';
$victim = [ 'to' => 'Victim@Example.org', 'subject' => 'Confirm', 'body' => '<p>Your link</p>', 'replyTo' => '' ];
$one = [];

for( $i = 1; $i <= \Nino\Mail::CONFIRM_TO_CAP + 1; $i++ ) {
	$_SERVER['REMOTE_ADDR'] = '198.51.100.'. $i;
	$one[] = \Nino\Mail::queue( $appData, $victim, \Nino\Mail::CONFIRM );
	$reason = \Nino\Mail::queueRefused( $appData );
}

check( 'one address is taken twenty times an hour over all networks: the 21st, from a 21st network, is refused as ratelimited', count( array_filter( array_slice( $one, 0, 20 ) ) ) === 20 && $one[20] === '' && $reason === 'ratelimited' && \Nino\Mail::rateLimited( $appData ) === true && count( $waiting() ) === 20 );
$_SERVER['REMOTE_ADDR'] = '127.0.0.1';
$upper = [ 'to' => 'VICTIM@EXAMPLE.ORG' ] + $victim;
check( '...the recipient is the address in lower case: another way of writing it is the same one', \Nino\Mail::queue( $appData, $upper, \Nino\Mail::CONFIRM ) === '' && \Nino\Mail::queueRefused( $appData ) === 'ratelimited' );

$reset();
$_SERVER['REMOTE_ADDR'] = '203.0.113.9';
$cap = \Nino\Mail::CONFIRM_NET_CAP;

for( $i = 1; $i <= $cap; $i++ ) {

	\Nino\Mail::queue( $appData, $mail( $i ), \Nino\Mail::CONFIRM );

	if( $i % \Nino\MailQueue::MAX_CONFIRM === 0 )
		$empty();
}

$before = $toTries( 'person1@example.com' );
\Nino\Mail::queue( $appData, $mail( 1 ), \Nino\Mail::CONFIRM );
\Nino\Mail::queue( $appData, $mail( 1 ), \Nino\Mail::CONFIRM );
check( 'the network is counted before the recipient: a try the network refuses leaves the counter of the recipient as it was', $before === 1 && $toTries( 'person1@example.com' ) === 1 && $tries( 'mailconfirm-net', '203.0.113.9' ) === $cap + 2 );
$_SERVER['REMOTE_ADDR'] = '127.0.0.1';

echo "\n";
echo "The cap of the client\n";

$reset();
$appData['/nino/mail/cap'] = 1;
$six = [];

for( $i = 1; $i <= 6; $i++ )
	$six[$i] = \Nino\Mail::queue( $appData, $mail( $i ), \Nino\Mail::CONFIRM );

check( 'the kind is not counted by the cap of the client: with a cap of one, six mails of the kind are taken and the counter of the client was never tried', count( array_filter( $six ) ) === 6 && ninoCounter( $appData, 'ratelimit' ) === [] );

$reset();
$appData['/nino/mail/cap'] = 1;
\Nino\Mail::queue( $appData, $mail( 1 ) );
$full = \Nino\Mail::queue( $appData, $mail( 2 ) );
$kept = \Nino\Mail::queue( $appData, $mail( 3 ), \Nino\Mail::CONFIRM );
check( '...and a cap of the client that is used up does not keep it out: the mail of the kind CLIENT is refused, the one of the kind CONFIRM is taken', $full === '' && $kept !== '' );
check( '...with the cap of the client used up by CLIENT alone, the refusal of the next CLIENT mail is the cap of the client', \Nino\Mail::queue( $appData, $mail( 4 ) ) === '' && \Nino\Mail::queueRefused( $appData ) === 'ratelimited' );
$appData['/nino/mail/cap'] = 0;

$reset();
$appData['/nino/mail/cap'] = 0;
$zero = [];

for( $i = 1; $i <= \Nino\Mail::CONFIRM_TO_CAP + 1; $i++ )
	$zero[] = \Nino\Mail::queue( $appData, $mail( 1 ), \Nino\Mail::CONFIRM );

check( 'a cap of the client of 0 (none) leaves the caps of the kind in force: the 21st mail to one address is refused', count( array_filter( array_slice( $zero, 0, 20 ) ) ) === 20 && $zero[20] === '' && \Nino\Mail::queueRefused( $appData ) === 'ratelimited' );

echo "\n";
echo "The address that counts\n";

$reset();
$spelled = [];

foreach( [ '"victim"@example.org', '"v\\ictim"@example.org', 'victim@[192.0.2.1]', 'victim@[IPv6:2001:db8::1]' ] as $address ) {
	$id = \Nino\Mail::queue( $appData, [ 'to' => $address ] + $mail( 1 ), \Nino\Mail::CONFIRM );
	$spelled[] = $id === '' && \Nino\Mail::queueRefused( $appData ) === 'invalid';
}

check( 'an address with a quoted local part, a backslash form or a domain literal is refused as invalid, and no counter entry is written', $spelled === [ true, true, true, true ] && ninoCounter( $appData, 'mailconfirm-net' ) === [] && ninoCounter( $appData, 'mailconfirm-to' ) === [] && $waiting() === [] );
check( '...the plain form of the address is taken', \Nino\Mail::queue( $appData, [ 'to' => 'victim@example.org' ] + $mail( 1 ), \Nino\Mail::CONFIRM ) !== '' );

$reset();
$names = [];

for( $i = 1; $i <= \Nino\Mail::CONFIRM_TO_CAP - 3; $i++ )
	\Nino\Mail::queue( $appData, [ 'to' => 'victim@example.org' ] + $mail( 1 ), \Nino\Mail::CONFIRM );

foreach( [ 'Someone <victim@example.org>', 'Other <victim@example.org>', 'victim@example.org', 'Third <victim@example.org>' ] as $address )
	$names[] = \Nino\Mail::queue( $appData, [ 'to' => $address ] + $mail( 1 ), \Nino\Mail::CONFIRM );

check( 'the recipient is the checked address, not the text that was given: after 17 plain tries, three spellings with a name and the plain one are one recipient, and the 21st is refused', $names[0] !== '' && $names[1] !== '' && $names[2] !== '' && $names[3] === '' && $toTries( 'victim@example.org' ) === 21 );

$reset();
\Nino\Mail::queue( $appData, $mail( 1 ), \Nino\Mail::CONFIRM );
$netEntry = ninoCounter( $appData, 'mailconfirm-net' );
$toEntry = ninoCounter( $appData, 'mailconfirm-to' );
$left = static fn( array $entries ): int => (int) ( array_values( $entries )[0]['reset'] ?? 0 ) - time();
check( 'both windows last an hour: the entry of each counter runs out within the hour and not before its last minute', $left( $netEntry ) > 3590 && $left( $netEntry ) <= 3600 && $left( $toEntry ) > 3590 && $left( $toEntry ) <= 3600 );

echo "\n";
echo "What is kept, and what the other calls say\n";

$reset();
$id = \Nino\Mail::queue( $appData, $mail( 7 ), \Nino\Mail::CONFIRM, 'signup/seven' );
$entry = $waiting()[$id] ?? [];
check( 'a mail of the kind is stored as a mail of the kind CLIENT, with its address as it was given', $id !== '' && ( $entry['kind'] ?? '' ) === 'client' && ( $entry['to'] ?? '' ) === 'person7@example.com' );
$netBefore = $tries( 'mailconfirm-net', '127.0.0.1' );
$again = \Nino\Mail::queue( $appData, $mail( 7 ), \Nino\Mail::CONFIRM, 'signup/seven' );
check( 'a second queue() under a known key answers its id and counts nothing', $again === $id && $tries( 'mailconfirm-net', '127.0.0.1' ) === $netBefore && $toTries( 'person7@example.com' ) === 1 && count( $waiting() ) === 1 );
$conflict = \Nino\Mail::queue( $appData, $mail( 8 ), \Nino\Mail::CONFIRM, 'signup/seven' );
check( '...and another mail under it is a conflict, as for any kind', $conflict === '' && \Nino\Mail::queueRefused( $appData ) === 'conflict' );

$reset();
$taken = [];
$refused = \Nino\Mail::sendSystem( $appData, [ $mail( 1 ) ], \Nino\Mail::CONFIRM );
check( 'sendSystem() refuses the kind as one it does not know: nothing is sent and no counter of the kind was tried', $refused === false && $taken === [] && ninoCounter( $appData, 'mailconfirm-net' ) === [] && ninoCounter( $appData, 'mailconfirm-to' ) === [] );
$appData['/nino/mail/cap'] = 5;
check( 'send() and sendAll() have no kind: a call of them is counted by the cap of the client as it was, and not by the counters of the kind', \Nino\Mail::send( $appData, 'a@example.com', 's', 'b', '' ) === true && ninoCounter( $appData, 'mailconfirm-net' ) === [] && ninoCounter( $appData, 'ratelimit' ) !== [] );

$reset();
$delivered = \Nino\Mail::queue( $appData, $mail( 1 ), \Nino\Mail::CONFIRM );
$taken = [];
$result = \Nino\Mail::deliverQueued( $appData );
check( 'a mail of the kind is delivered by the outbox as the mail of a client is: the transport takes it', $delivered !== '' && $result['delivered'] === 1 && count( $taken ) === 1 && $taken[0]['to'] === 'person1@example.com' );

echo "\n";
echo "Six people behind one router, over requests of a site\n";

// A route of a fixture feature: the visitor writes an address, the feature queues the confirmation to it. Six requests come from one address,
// as six people behind one router do, and every one of the six is in the outbox
final class ConfirmFixture {

	public static function signup( array &$appData, array &$request ): void {

		$id = \Nino\Mail::queue( $appData, [ 'to' => (string) ( $_POST['email'] ?? '' ), 'subject' => 'Confirm your sign-up', 'body' => '<p>Your link</p>', 'replyTo' => '' ], \Nino\Mail::CONFIRM );

		$request['/nino/http/response']['statusCode'] = 303;
		$request['/nino/http/response']['header']['Location'] = $id !== '' ? '/signup?state=sent' : '/signup?state=refused';
	}
}

// A route of a fixture feature: the contact form of a visitor, one mail of the kind CLIENT to the owner of the site
final class ConfirmContactFixture {

	public static function contact( array &$appData, array &$request ): void {

		$id = \Nino\Mail::queue( $appData, [ 'to' => 'owner@example.com', 'subject' => 'Contact', 'body' => '<p>Hello</p>', 'replyTo' => '' ] );

		$request['/nino/http/response']['statusCode'] = 303;
		$request['/nino/http/response']['header']['Location'] = $id !== '' ? '/contact?state=sent' : '/contact?state='. \Nino\Mail::queueRefused( $appData );
	}
}

$reset();
$appData['/nino/mail/cap'] = 5;
$site = $appData;
$site['/nino/http/routes']['POST://signup'] = [ 'uri' => '/signup', 'csrf' => false ];
\Nino\Callbacks::registerCallback( $site, '/nino/http/response/POST://signup', [ ConfirmFixture::class, 'signup' ] );
$locations = [];

for( $i = 1; $i <= 6; $i++ ) {

	$_POST = [ 'email' => 'class'. $i. '@example.com' ];
	$visit = ninoVisit( $site, '/signup', 'POST', [ 'REMOTE_ADDR' => '192.0.2.50' ] );
	\Nino\Http::response( $site, $visit );
	$locations[] = (string) ( $visit['/nino/http/response']['header']['Location'] ?? '' );
}

$_POST = [];
$recipients = array_column( $waiting(), 'to' );
sort( $recipients );
check( 'six people from one network each sign up: all six answers lead to the page of the sent mail and all six confirmations are in the outbox', $locations === array_fill( 0, 6, '/signup?state=sent' ) && count( $recipients ) === 6 && $recipients === [ 'class1@example.com', 'class2@example.com', 'class3@example.com', 'class4@example.com', 'class5@example.com', 'class6@example.com' ] );

echo "\n";
echo "The share of the places of the visitors\n";

// The delivery stands still in this part: no run of it, so what a network is let to queue waits. The kind may hold half of the places of the
// visitors (MailQueue::MAX_CONFIRM) and the other half is for the mails of other visitors. Every mail is asked from a network of its own where
// the cap of the client (5) or the caps of the kind would end the test before the share does
$share = \Nino\MailQueue::MAX_CONFIRM;
$from = static function( string $ip, callable $call ) {
	$_SERVER['REMOTE_ADDR'] = $ip;
	$answer = $call();
	$_SERVER['REMOTE_ADDR'] = '127.0.0.1';
	return $answer;
};
// The calls work on $appData itself: an arrow function would hand them a copy of it
$confirm = static function( string $ip, int $i, string $key = '' ) use ( &$appData, $mail, $from ): string {
	return $from( $ip, static function() use ( &$appData, $mail, $i, $key ): string {
		return \Nino\Mail::queue( $appData, $mail( $i ), \Nino\Mail::CONFIRM, $key );
	} );
};
$client = static function( string $ip, int $i ) use ( &$appData, $mail, $from ): string {
	return $from( $ip, static function() use ( &$appData, $mail, $i ): string {
		return \Nino\Mail::queue( $appData, $mail( $i ) );
	} );
};
$appData['/nino/mail/cap'] = 5;

check( 'the share of the kind is half of the places of the visitors', $share === 30 && $share === \Nino\MailQueue::MAX_CLIENT >> 1 );

$reset();
$answers = [];
$why = [];

for( $i = 1; $i <= \Nino\Mail::CONFIRM_NET_CAP; $i++ ) {

	$answers[$i] = $confirm( '192.0.2.1', $i );
	$why[$i] = \Nino\Mail::queueRefused( $appData );
}

check( 'sixty mails of the kind from one network with no delivery: thirty are taken, thirty are refused as full, and the counter of the network holds thirty', count( array_filter( $answers ) ) === 30 && count( array_filter( $why, static fn( string $reason ): bool => $reason === 'full' ) ) === 30 && count( $waiting() ) === 30 && $tries( 'mailconfirm-net', '192.0.2.1' ) === 30 );

$other = $client( '198.51.100.7', 1001 );
check( '...the next mail of a visitor of another network is taken', $other !== '' && count( $waiting() ) === 31 );

$appData['/nino/mail/cap'] = 5;
$site = $appData;
$site['/nino/http/routes']['POST://contact'] = [ 'uri' => '/contact', 'csrf' => false ];
\Nino\Callbacks::registerCallback( $site, '/nino/http/response/POST://contact', [ ConfirmContactFixture::class, 'contact' ] );
$visit = ninoVisit( $site, '/contact', 'POST', [ 'REMOTE_ADDR' => '198.51.100.10' ] );
\Nino\Http::response( $site, $visit );
check( '...and so is the request of a site to a contact route: the answer is the page of the sent mail', ( $visit['/nino/http/response']['header']['Location'] ?? '' ) === '/contact?state=sent' && count( $waiting() ) === 32 );

$_SERVER['REMOTE_ADDR'] = '127.0.0.1';
$fresh = $confirm( '203.0.113.3', 2001 );
check( 'a mail of the kind from a network that asked for none is refused as full while the share is taken, and neither counter of the kind was tried', $fresh === '' && \Nino\Mail::queueRefused( $appData ) === 'full' && \Nino\Mail::rateLimited( $appData ) === false && $tries( 'mailconfirm-net', '203.0.113.3' ) === 0 && $toTries( 'person2001@example.com' ) === 0 && count( $waiting() ) === 32 );

$reset();
$keyed = $confirm( '192.0.2.5', 1, 'signup/keyed' );

for( $i = 2; $i <= $share; $i++ )
	$confirm( '192.0.2.5', $i );

$netBefore = $tries( 'mailconfirm-net', '192.0.2.5' );
$second = $confirm( '192.0.2.5', 1, 'signup/keyed' );
check( 'with the share taken, a key that is known answers its id before the share is asked, and counts nothing', $keyed !== '' && count( $waiting() ) === $share && $second === $keyed && $tries( 'mailconfirm-net', '192.0.2.5' ) === $netBefore && $toTries( 'person1@example.com' ) === 1 );
check( '...and another mail under that key is a conflict, not full', $confirm( '192.0.2.5', 99, 'signup/keyed' ) === '' && \Nino\Mail::queueRefused( $appData ) === 'conflict' );

$reset();

for( $i = 1; $i <= 59; $i++ )
	$client( '198.51.'. $i. '.2', 3000 + $i );

$last = $confirm( '192.0.2.4', 1 );
$next = $confirm( '192.0.2.4', 2 );
check( 'the share is a ceiling and no reserve: after 59 mails of visitors one of the kind is taken and the next is refused as full', $last !== '' && $next === '' && \Nino\Mail::queueRefused( $appData ) === 'full' && count( $waiting() ) === 60 );

$reset();

for( $i = 1; $i <= $share; $i++ )
	$confirm( '192.0.2.6', $i );

for( $i = 1; $i <= 30; $i++ )
	$client( '198.51.'. $i. '.3', 4000 + $i );

check( 'thirty of the kind and thirty of visitors fill the places of the visitors: the next mail of a visitor is refused as full', $client( '198.51.200.3', 4100 ) === '' && \Nino\Mail::queueRefused( $appData ) === 'full' && count( $waiting() ) === 60 );

$reset();

for( $i = 1; $i <= $share; $i++ )
	$confirm( '192.0.2.7', $i );

$refusing = $appData;
\Nino\Callbacks::registerCallback( $refusing, \Nino\Mail::TRANSPORT, static function( array &$appData, array &$mail ): void {
	$mail['sent'] = false;
} );
$run = \Nino\Mail::deliverQueued( $refusing, 100 );
$tried = count( array_filter( $waiting(), static fn( array $entry ): bool => $entry['tries'] === 1 ) );
$over = $confirm( '192.0.2.8', 5000 );
check( 'after a run in which the transport refused every mail, the mails are still marked: all thirty wait with one try and the next of the kind is refused as full', $tried === $share && count( array_filter( $waiting(), static fn( array $entry ): bool => ( $entry['confirm'] ?? false ) === true ) ) === $share && $over === '' && \Nino\Mail::queueRefused( $appData ) === 'full' );

// The outbox asks for the share a second time under its lock, where a second request may have taken the last place since peek() looked
$reset();

for( $i = 1; $i <= $share; $i++ )
	$confirm( '192.0.2.14', $i );

$direct = \Nino\MailQueue::add( $appData, $mail( 8000 ), \Nino\Mail::CONFIRM, '', hash( 'sha256', 'direct' ) );
check( 'the outbox itself refuses a mail of the kind over the share, where it is asked directly with thirty marked mails waiting', $direct === [ 'id' => '', 'refused' => 'full' ] && count( $waiting() ) === $share );

$reset();
$id = $confirm( '192.0.2.9', 1 );
$plain = $client( '198.51.100.11', 2 );
$entries = $waiting();
$stored = (string) file_get_contents( $path( \Nino\MailQueue::WAITING ) );
check( 'a mail of the kind is stored as kind client with a mark, and a mail of a visitor has no mark in its bytes', ( $entries[$id]['kind'] ?? '' ) === 'client' && ( $entries[$id]['confirm'] ?? null ) === true && array_key_exists( 'confirm', $entries[$plain] ?? [ 'confirm' => 1 ] ) === false && substr_count( $stored, 'confirm' ) === 1 );

$reset();

for( $i = 1; $i <= $share; $i++ )
	$confirm( '192.0.2.12', $i );

$delivered = \Nino\Mail::deliverQueued( $appData, 100 );
check( 'after the delivery the places are free: thirty mails were delivered and a mail of the kind is taken after it', $delivered['delivered'] === $share && $confirm( '192.0.2.12', 6000 ) !== '' );

$reset();
$appData['/nino/mail/cap'] = 5;

for( $i = 1; $i <= $share; $i++ )
	$confirm( '192.0.2.13', $i );

$void = $from( '198.51.100.12', static function() use ( &$appData, $mail ): string {
	return \Nino\Mail::queue( $appData, $mail( 7000 ), \Nino\Mail::VOID );
} );
check( 'a mail to nobody is no mail of the kind: it is taken while the share of the kind is taken', $void !== '' );

ninoDone( $appData );
