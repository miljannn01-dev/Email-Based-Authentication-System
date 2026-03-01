<?php
require __DIR__ . '/../PHPMailer-master/src/Exception.php';
require __DIR__ . '/../PHPMailer-master/src/PHPMailer.php';
require __DIR__ . '/../PHPMailer-master/src/SMTP.php';

use PHPMailer\PHPMailer\PHPMailer;
use PHPMailer\PHPMailer\Exception;

class User {

    private $conn;

    public function __construct($conn) {
        $this->conn = $conn;
    }

    /* ===== REGISTER ===== */
    public function register($email, $password) {

        // Validate email
        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            return "Invalid email format.";
        }

        // Validate password length
        if (strlen($password) < 6) {
            return "Password must be at least 6 characters.";
        }

        // Check if email already exists
        $stmt = $this->conn->prepare("SELECT id FROM users WHERE email = ?");
        $stmt->bind_param("s", $email);
        $stmt->execute();
        $stmt->store_result();

        if ($stmt->num_rows > 0) {
            return "Email already registered.";
        }
        $stmt->close();

        // Hash password and generate verification code
        $hashedPassword = password_hash($password, PASSWORD_BCRYPT);
        $verificationCode = bin2hex(random_bytes(16));

        // Prepare to insert user
        $stmt = $this->conn->prepare(
            "INSERT INTO users (email, password, verification_code, is_verified)
             VALUES (?, ?, ?, 0)"
        );
        $stmt->bind_param("sss", $email, $hashedPassword, $verificationCode);

        // Attempt to send verification email
        $mail = new PHPMailer(true);
        try {
            // SMTP configuration
            $mail->isSMTP();
            $mail->Host       = 'smtp.gmail.com';
            $mail->SMTPAuth   = true;
            $mail->Username   = 'miljannn01@gmail.com';      // Your Gmail
            $mail->Password   = 'ysjdpcykqfsufgzq';       // Gmail App Password
            $mail->SMTPSecure = PHPMailer::ENCRYPTION_STARTTLS;
            $mail->Port       = 587;

            $mail->setFrom('miljannn01@gmail.com', 'Email Auth System');
            $mail->addAddress($email);

            $link = "http://localhost/php-email-auth/index.php?action=verify&code=$verificationCode";

            $mail->isHTML(true);
            $mail->Subject = 'Verify Your Email';
            $mail->Body = "
                <h3>Email Verification</h3>
                <p>Click the link below to verify your account:</p>
                <a href='$link'>Verify Account</a>
            ";

            // Send the email first
            $mail->send();

            // Insert user into DB **only if email is sent successfully**
            if ($stmt->execute()) {
                return "Registration successful! Please check your email to verify your account.";
            } else {
                return "Registration failed. Please try again.";
            }

        } catch (Exception $e) {
            return "Mailer Error: {$mail->ErrorInfo}. Registration cancelled.";
        }
    }

    /* ===== VERIFY ===== */
    public function verify($code) {
        $stmt = $this->conn->prepare(
            "UPDATE users
             SET is_verified = 1,
                 verification_code = NULL
             WHERE verification_code = ?"
        );
        $stmt->bind_param("s", $code);

        if ($stmt->execute() && $stmt->affected_rows > 0) {
            return true;
        }
        return false;
    }

    /* ===== LOGIN ===== */
    public function login($email, $password) {

        $stmt = $this->conn->prepare("SELECT * FROM users WHERE email = ?");
        $stmt->bind_param("s", $email);
        $stmt->execute();
        $result = $stmt->get_result();

        if ($result->num_rows === 1) {
            $user = $result->fetch_assoc();

            if (password_verify($password, $user['password'])) {
                if ($user['is_verified'] == 1) {
                    return $user;
                } else {
                    return "Please verify your email first.";
                }
            }
        }

        return "Invalid email or password.";
    }
}
?>