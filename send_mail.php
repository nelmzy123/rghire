<?php
use PHPMailer\PHPMailer\PHPMailer;
use PHPMailer\PHPMailer\Exception;

require 'phpmailer/src/Exception.php';
require 'phpmailer/src/PHPMailer.php';
require 'phpmailer/src/SMTP.php';

// Load config if present
if (file_exists(__DIR__ . '/config.php')) {
    require __DIR__ . '/config.php';
}

// Helper to read env or define defaults if constants not defined
function env_or_default($const, $env, $default='') {
    if (defined($const)) return constant($const);
    $v = getenv($env);
    return $v !== false ? $v : $default;
}

$SMTP_HOST = env_or_default('SMTP_HOST', 'SMTP_HOST', '');
$SMTP_PORT = (int) env_or_default('SMTP_PORT', 'SMTP_PORT', 587);
$SMTP_SECURE = env_or_default('SMTP_SECURE', 'SMTP_SECURE', 'tls');
$SMTP_USER = env_or_default('SMTP_USER', 'SMTP_USER', '');
$SMTP_PASS = env_or_default('SMTP_PASS', 'SMTP_PASS', '');
$MAIL_FROM = env_or_default('MAIL_FROM', 'MAIL_FROM', $SMTP_USER ?: 'no-reply@example.com');
$MAIL_FROM_NAME = env_or_default('MAIL_FROM_NAME', 'MAIL_FROM_NAME', 'RG Trailer Hire');
$RECIPIENT_EMAIL = env_or_default('RECIPIENT_EMAIL', 'RECIPIENT_EMAIL', $MAIL_FROM);
$RECAPTCHA_SECRET = env_or_default('RECAPTCHA_SECRET', 'RECAPTCHA_SECRET', '');
$SITE_URL = env_or_default('SITE_URL', 'SITE_URL', '');
$SITE_NAME = env_or_default('SITE_NAME', 'SITE_NAME', 'RG Trailer Hire');

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    // Basic honeypot
    if (!empty($_POST['website'])) {
        http_response_code(403);
        exit('Spam detected.');
    }

    // Trim and sanitize inputs
    $name    = trim($_POST['name'] ?? '');
    $email   = trim($_POST['email'] ?? '');
    $phone   = trim($_POST['phone'] ?? '');
    $type    = trim($_POST['machinery_type'] ?? '');
    $machine = trim($_POST['machinery'] ?? '');
    $date    = trim($_POST['booking_date'] ?? '');
    $message = trim($_POST['message'] ?? '');
    $token   = $_POST['g-recaptcha-response'] ?? '';

    // Server-side validation
    if ($name === '' || $email === '' || $type === '' || $machine === '') {
        http_response_code(400);
        exit('Missing required fields.');
    }
    if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        http_response_code(400);
        exit('Invalid email address.');
    }

    // Allow-list validation to prevent tampering
    $allow = [
        'Trailers' => ['Box Trailer 8x5','Car Trailer','Mower/ATV Trailer','Horse Float'],
        'Mowers'   => ['Zero Turn Club Cadet 48','Zero Turn Kubota 48 with mulching'],
        'Tractors' => ['Tractor Slasher with front bucket'],
        'Equipment'=> ['Concrete Demo Saw','Jack Hammer']
    ];
    if (!array_key_exists($type, $allow) || !in_array($machine, $allow[$type], true)) {
        http_response_code(400);
        exit('Invalid selection.');
    }

    // Verify reCAPTCHA if a secret is configured
    if ($RECAPTCHA_SECRET) {
        if (!$token) {
            http_response_code(400);
            exit('Captcha missing.');
        }
        $ch = curl_init('https://www.google.com/recaptcha/api/siteverify');
        $postFields = http_build_query([
            'secret' => $RECAPTCHA_SECRET,
            'response' => $token,
            'remoteip' => $_SERVER['REMOTE_ADDR'] ?? null
        ]);
        curl_setopt_array($ch, [
            CURLOPT_POST => true,
            CURLOPT_POSTFIELDS => $postFields,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT => 5,
        ]);
        $resp = curl_exec($ch);
        $err  = curl_error($ch);
        curl_close($ch);

        if ($resp === false) {
            http_response_code(502);
            exit('Captcha verification failed: network error.');
        }
        $data = json_decode($resp, true);
        if (!($data['success'] ?? false)) {
            http_response_code(400);
            exit('Captcha verification failed.');
        }
    }

    // Build email to site owner
    $mail = new PHPMailer(true);
    try {
        $mail->isSMTP();
        $mail->Host       = $SMTP_HOST;
        $mail->SMTPAuth   = true;
        $mail->Username   = $SMTP_USER;
        $mail->Password   = $SMTP_PASS;
        $mail->SMTPSecure = $SMTP_SECURE;
        $mail->Port       = $SMTP_PORT;

        $mail->setFrom($MAIL_FROM, $MAIL_FROM_NAME);
        $mail->addAddress($RECIPIENT_EMAIL);
        if ($email) {
            $mail->addReplyTo($email, $name);
        }
        $mail->isHTML(true);
        $mail->Subject = "New enquiry: {$type} - {$machine}";
        $body  = "<h2>New Hire Enquiry</h2>";
        $body .= "<p><strong>Name:</strong> ".htmlspecialchars($name)."</p>";
        $body .= "<p><strong>Email:</strong> ".htmlspecialchars($email)."</p>";
        if ($phone) $body .= "<p><strong>Phone:</strong> ".htmlspecialchars($phone)."</p>";
        $body .= "<p><strong>Type:</strong> ".htmlspecialchars($type)."</p>";
        $body .= "<p><strong>Machine:</strong> ".htmlspecialchars($machine)."</p>";
        if ($date) $body .= "<p><strong>Preferred date:</strong> ".htmlspecialchars($date)."</p>";
        if ($message) $body .= "<p><strong>Message:</strong><br>".nl2br(htmlspecialchars($message))."</p>";
        $mail->Body = $body;
        $mail->AltBody = "New hire enquiry\n"
                       . "Name: $name\n"
                       . "Email: $email\n"
                       . ($phone ? "Phone: $phone\n" : '')
                       . "Type: $type\n"
                       . "Machine: $machine\n"
                       . ($date ? "Preferred date: $date\n" : '')
                       . ($message ? "Message:\n$message\n" : '');

        $mail->send();

        // Confirmation email to customer
        if ($email) {
            $confirmation = new PHPMailer(true);
            $confirmation->isSMTP();
            $confirmation->Host       = $SMTP_HOST;
            $confirmation->SMTPAuth   = true;
            $confirmation->Username   = $SMTP_USER;
            $confirmation->Password   = $SMTP_PASS;
            $confirmation->SMTPSecure = $SMTP_SECURE;
            $confirmation->Port       = $SMTP_PORT;

            $confirmation->setFrom($MAIL_FROM, $MAIL_FROM_NAME);
            $confirmation->addAddress($email, $name);
            $confirmation->isHTML(true);
            $confirmation->Subject = "Thanks for your enquiry - {$SITE_NAME}";
            $cbody  = "<p>Hi <strong>".htmlspecialchars($name)."</strong>,</p>";
            $cbody .= "<p>Thanks for your enquiry about <strong>".htmlspecialchars($type)." – ".htmlspecialchars($machine)."</strong>.</p>";
            if ($date) {
                $cbody .= "<p>Your preferred booking date was: <strong>".htmlspecialchars($date)."</strong>.</p>";
            }
            $cbody .= "<p>We’ve received your message and will be in touch shortly.</p>";
            if ($SITE_URL) {
                $cbody .= "<p><a href=\"".htmlspecialchars($SITE_URL)."\">Return to website</a></p>";
            }
            $cbody .= "<p>Best regards,<br>".htmlspecialchars($MAIL_FROM_NAME)."</p>";
            $confirmation->Body = $cbody;
            $confirmation->AltBody = "Hi $name,\n\nThanks for your enquiry about $type – $machine."
                                   . ($date ? "\nPreferred date: $date" : '')
                                   . "\nWe’ll be in touch shortly.\n\n$MAIL_FROM_NAME";

            $confirmation->send();
        }

        header('Location: thank-you.html', true, 302);
        exit;
    } catch (Exception $e) {
        http_response_code(500);
        echo "Message could not be sent. Mailer Error: {$mail->ErrorInfo}";
    }
} else {
    http_response_code(405);
    echo 'Method not allowed.';
}
