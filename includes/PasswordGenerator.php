<?php
/**
 * PasswordGenerator - Pure Data Structure for Password Generation and Analysis
 * Implements secure password generation with strength checking
 * Used for generating strong passwords and analyzing password security
 */
class PasswordGenerator {
    private $lowercase;
    private $uppercase;
    private $numbers;
    private $symbols;
    private $ambiguous; // Characters that can be confusing

    public function __construct() {
        $this->lowercase = 'abcdefghijklmnopqrstuvwxyz';
        $this->uppercase = 'ABCDEFGHIJKLMNOPQRSTUVWXYZ';
        $this->numbers = '0123456789';
        $this->symbols = '!@#$%^&*()_+-=[]{}|;:,.<>?';
        $this->ambiguous = 'Il1O0'; // Characters that look similar
    }

    /**
     * Generate secure password - O(n) where n is password length
     */
    public function generate($length = 12, $includeUppercase = true, $includeNumbers = true, $includeSymbols = true, $excludeAmbiguous = false) {
        $chars = $this->lowercase;

        if ($includeUppercase) {
            $chars .= $this->uppercase;
        }

        if ($includeNumbers) {
            $chars .= $this->numbers;
        }

        if ($includeSymbols) {
            $chars .= $this->symbols;
        }

        if ($excludeAmbiguous) {
            $chars = str_replace(str_split($this->ambiguous), '', $chars);
        }

        // Start with empty password
        $password = '';
        
        // Ensure at least one character from each selected type
        $password .= $this->lowercase[rand(0, strlen($this->lowercase) - 1)];

        if ($includeUppercase) {
            $availableUpper = $excludeAmbiguous ?
                str_replace(str_split($this->ambiguous), '', $this->uppercase) :
                $this->uppercase;
            $password .= $availableUpper[rand(0, strlen($availableUpper) - 1)];
        }

        if ($includeNumbers) {
            $availableNumbers = $excludeAmbiguous ?
                str_replace(str_split($this->ambiguous), '', $this->numbers) :
                $this->numbers;
            $password .= $availableNumbers[rand(0, strlen($availableNumbers) - 1)];
        }
        
        if ($includeSymbols) {
            $password .= $this->symbols[rand(0, strlen($this->symbols) - 1)];
        }

        // Add remaining characters to reach the desired length
        $remainingLength = $length - strlen($password);
        for ($i = 0; $i < $remainingLength; $i++) {
            $password .= $chars[rand(0, strlen($chars) - 1)];
        }

        // Shuffle the password for better randomness
        return str_shuffle($password);
    }

    /**
     * Generate multiple passwords at once
     */
    public function generateMultiple($count = 5, $length = 12, $options = []) {
        $passwords = [];
        for ($i = 0; $i < $count; $i++) {
            $passwords[] = $this->generate(
                $length,
                $options['uppercase'] ?? true,
                $options['numbers'] ?? true,
                $options['symbols'] ?? true,
                $options['excludeAmbiguous'] ?? false
            );
        }
        return $passwords;
    }
    
    /**
     * Check password strength - returns score 0-100 and feedback
     */
    public function checkStrength($password) {
        $score = 0;
        $feedback = [];
        
        // Basic checks
        $length = strlen($password);
        $hasLower = preg_match('/[a-z]/', $password);
        $hasUpper = preg_match('/[A-Z]/', $password);
        $hasNumbers = preg_match('/[0-9]/', $password);
        $hasSymbols = preg_match('/[!@#$%^&*()_+\-=\[\]{}|;:,.<>?]/', $password);

        // Lowercase check (0-20 points)
        if ($hasLower) {
            $score += 20;
        } else {
            $feedback[] = "Include lowercase letters";
        }
        
        // Uppercase check (0-20 points)
        if ($hasUpper) {
            $score += 20;
        } else {
            $feedback[] = "Include uppercase letters";
        }
        
        // Numbers check (0-20 points)
        if ($hasNumbers) {
            $score += 20;
        } else {
            $feedback[] = "Include numbers";
        }
        
        // Symbols check (0-10 points)
        if ($hasSymbols) {
            $score += 10;
        } else {
            $feedback[] = "Include special characters";
        }

        // Bonus points for length and variety
        $varietyCount = ($hasLower ? 1 : 0) + ($hasUpper ? 1 : 0) + ($hasNumbers ? 1 : 0) + ($hasSymbols ? 1 : 0);
        if ($length >= 12 && $varietyCount >= 3) {
            $score += 10; // Length and variety bonus
        }
        
        // Length check
        if ($length < 8) {
            $score = max(0, $score - 30);
            $feedback[] = "Password is too short";
        } else if ($length < 10) {
            $score = max(0, $score - 15);
            $feedback[] = "Consider a longer password";
        }
        
        // Penalty for common patterns
        if ($this->hasCommonPatterns($password)) {
            $score = max(0, $score - 20);
            $feedback[] = "Avoid common patterns like '123456' or 'password'";
        }

        // Penalty for repeated characters
        if ($this->hasRepeatedChars($password)) {
            $score = max(0, $score - 10);
            $feedback[] = "Avoid repeated characters";
        }
        
        // Determine strength category
        $strength = "Very Weak";
        if ($score >= 80) $strength = "Very Strong";
        else if ($score >= 60) $strength = "Strong";
        else if ($score >= 40) $strength = "Medium";
        else if ($score >= 20) $strength = "Weak";
        
        return [
            'score' => $score,
            'strength' => $strength,
            'feedback' => $feedback
        ];
    }
    
    /**
     * Check for common password patterns
     */
    private function hasCommonPatterns($password) {
        $password = strtolower($password);
        
        $commonPatterns = [
            '/password/i',
            '/123456/i',
            '/qwerty/i',
            '/abc123/i',
            '/admin/i',
            '/welcome/i',
            '/letmein/i',
            '/monkey/i',
            '/1234/i'
        ];
        
        foreach ($commonPatterns as $pattern) {
            if (preg_match($pattern, $password)) {
                return true;
            }
        }
        return false;
    }

    /**
     * Check for repeated characters
     */
    private function hasRepeatedChars($password) {
        // Check for 3 or more consecutive same characters
        if (preg_match('/(.)\1{2,}/', $password)) {
            return true;
        }
        
        // Check for sequential characters
        $sequences = ['abcdefghijklmnopqrstuvwxyz', '0123456789', 'qwertyuiop', 'asdfghjkl', 'zxcvbnm'];
        foreach ($sequences as $seq) {
            for ($i = 0; $i < strlen($seq) - 2; $i++) {
                $pattern = substr($seq, $i, 3);
                if (stripos($password, $pattern) !== false) {
                    return true;
                }
            }
        }
        
        return false;
    }
}