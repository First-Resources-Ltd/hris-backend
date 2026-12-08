<?php

namespace App\Recruitment\Support;

use Illuminate\Encryption\Encrypter;
use RuntimeException;

/**
 * Candidate passwords are encrypted (reversibly, so HR can show a generated one) with CANDIDATE_PASSWORD_KEY.
 * api-recruitment-login has the same class and key: this project encrypts the passwords HR generates, the login
 * service decrypts them at login.
 */
class CandidatePassword
{
	private static function encrypter(): Encrypter
	{
		$key = (string) config('recruitment.candidate_password_key');
		if (str_starts_with($key, 'base64:')) $key = base64_decode(substr($key, 7));
		if (strlen($key) !== 32) throw new RuntimeException('CANDIDATE_PASSWORD_KEY is missing or not 32 bytes.');

		return new Encrypter($key, 'AES-256-CBC');
	}

	/** Characters of a generated password: letters and digits without look-alikes (0/O, 1/l/I). */
	private const ALPHABET = 'abcdefghijkmnpqrstuvwxyzABCDEFGHJKLMNPQRSTUVWXYZ23456789';

	/** A new temporary password: 12 characters, at least one letter and one digit. */
	public static function generate(int $length = 12): string
	{
		do {
			$password = '';
			for ($i = 0; $i < $length; $i++) {
				$password .= self::ALPHABET[random_int(0, strlen(self::ALPHABET) - 1)];
			}
		} while (!preg_match('/[A-Za-z]/', $password) || !preg_match('/[0-9]/', $password));

		return $password;
	}

	public static function encrypt(string $password): string
	{
		return self::encrypter()->encryptString($password);
	}

	public static function decrypt(string $stored): string
	{
		return self::encrypter()->decryptString($stored);
	}

	/** Whether $password is the stored one. A value that cannot be decrypted never matches. */
	public static function matches(string $password, string $stored): bool
	{
		try {
			return hash_equals(self::decrypt($stored), $password);
		} catch (\Illuminate\Contracts\Encryption\DecryptException) {
			return false;
		}
	}
}
