<?php

// Format validation only: this does not verify ownership or contact the number.
function studentRegistrationMobile(string $value): ?string {
    $value = trim($value);
    if ($value === '' || strlen($value) > 30 || !preg_match('/\A[+0-9 ()-]+\z/', $value)) return null;
    $number = str_replace([' ', '(', ')', '-'], '', $value);
    if (str_starts_with($number, '+60')) $number = substr($number, 3);
    elseif (str_starts_with($number, '0060')) $number = substr($number, 4);
    elseif (str_starts_with($number, '60')) $number = substr($number, 2);
    elseif (str_starts_with($number, '0')) $number = substr($number, 1);
    else return null;
    // Malaysian mobile formats, including 011, 0153/0159 and extended 019/018546.
    if (!preg_match('/\A(?:1[02-46-8][0-9]{7}|11[0-9]{8}|19[0-9]{7,8}|15(?:3[0-9]{6}|9[0-9]{7})|18546[0-9]{5})\z/', $number)) return null;
    return '+60' . $number;
}
