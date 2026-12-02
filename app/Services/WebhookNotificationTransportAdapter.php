<?php
declare(strict_types=1);

namespace App\Services;

final class WebhookNotificationTransportAdapter implements NotificationTransportAdapter
{
    private string $endpoint;
    private string $token;

    public function __construct(string $endpoint,string $token)
    {
        $parts=parse_url(trim($endpoint));
        if(!is_array($parts)||($parts['scheme']??'')!=='https'||empty($parts['host'])||isset($parts['user'])||isset($parts['pass'])||isset($parts['fragment'])||isset($parts['query'])||trim($token)==='') {
            throw new \InvalidArgumentException('A valid HTTPS webhook URL and non-empty token are required.');
        }
        $this->endpoint=$endpoint;
        $this->token=$token;
    }

    public function send(array $message): void
    {
        if(!function_exists('curl_init'))throw new \RuntimeException('The cURL extension is required for webhook delivery.');
        $payload=json_encode([
            'notification_id'=>(int)$message['id'],
            'channel'=>(string)$message['channel'],
            'to'=>(string)$message['destination'],
            'subject'=>(string)$message['subject'],
            'body'=>(string)$message['body'],
        ],JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES);
        $handle=curl_init($this->endpoint);
        if($handle===false)throw new \RuntimeException('Could not initialize webhook transport.');
        curl_setopt_array($handle,[
            CURLOPT_POST=>true,
            CURLOPT_POSTFIELDS=>$payload,
            CURLOPT_HTTPHEADER=>['Content-Type: application/json','Accept: application/json','Authorization: Bearer '.$this->token],
            CURLOPT_RETURNTRANSFER=>true,
            CURLOPT_CONNECTTIMEOUT=>5,
            CURLOPT_TIMEOUT=>15,
            CURLOPT_FOLLOWLOCATION=>false,
            CURLOPT_MAXREDIRS=>0,
            CURLOPT_SSL_VERIFYPEER=>true,
            CURLOPT_SSL_VERIFYHOST=>2,
        ]);
        $response=curl_exec($handle);
        $status=(int)curl_getinfo($handle,CURLINFO_RESPONSE_CODE);
        $failed=$response===false;
        curl_close($handle);
        if($failed||$status<200||$status>=300)throw new \RuntimeException('Webhook notification delivery failed with HTTP status '.$status.'.');
    }
}
