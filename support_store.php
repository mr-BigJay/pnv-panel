<?php
// The lock must survive replacement of the data file. Keep its handle in caller scope.
function chatLock($file){
    $h = fopen($file.'.lock','c');
    if (!$h || !flock($h,LOCK_EX)) throw new RuntimeException('support lock unavailable');
    return $h;
}

function chatRead($file){
    if (!is_file($file)) return [];
    $data = json_decode(file_get_contents($file),true,512,JSON_THROW_ON_ERROR);
    if (!is_array($data)) throw new RuntimeException('Invalid conversation store');
    foreach ($data as $t) {
        if (!is_array($t) || !isset($t['user']) || !is_array($t['messages'] ?? []))
            throw new RuntimeException('Invalid ticket');
    }
    return $data;
}

function chatCommit($file,$data){
    $json=json_encode(array_values($data),JSON_UNESCAPED_UNICODE|JSON_THROW_ON_ERROR);
    $tmp=$file.'.'.bin2hex(random_bytes(10)).'.tmp';
    try {
        $fp=fopen($tmp,'xb');
        if (!$fp || !chmod($tmp,0600) || fwrite($fp,$json)!==strlen($json) || !fflush($fp))
            throw new RuntimeException('Cannot write messages');
        if (function_exists('fsync') && !fsync($fp)) throw new RuntimeException('Cannot flush messages');
        fclose($fp);
        if (!rename($tmp,$file)) throw new RuntimeException('Cannot publish messages');
    } finally {
        if (is_file($tmp)) unlink($tmp);
    }
    return true;
}
