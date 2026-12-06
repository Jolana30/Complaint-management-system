<?php

declare(strict_types=1);

namespace AmboCMS\Notifications;

use AmboCMS\Security\AccessPolicy;
use AmboCMS\Config\Env;
use AmboCMS\Http\HttpClientInterface;
use AmboCMS\Workflow\ComplaintStateMachine;
use PDO;

/**
 * Telegram Bot API channel & webhook command handler (@AmboCMSBot).
 */
final class TelegramChannel
{
    public function __construct(
        private readonly HttpClientInterface $http,
        private readonly ?PDO $pdo = null
    ) {
    }

    /**
     * Send a message with optional inline keyboard buttons.
     *
     * @param array<int, array<int, array{text: string, url?: string, callback_data?: string}>> $inlineKeyboard
     * @return array{ok: bool, status: string, message_id: ?string, error: ?string}
     */
    public function sendMessage(string $chatId, string $htmlText, array $inlineKeyboard = []): array
    {
        $token = Env::get('TELEGRAM_BOT_TOKEN');
        if ($token === '') {
            return [
                'ok' => true,
                'status' => 'simulated',
                'message_id' => 'tg-sim-' . bin2hex(random_bytes(4)),
                'error' => null,
            ];
        }

        $payload = [
            'chat_id' => $chatId,
            'text' => $htmlText,
            'parse_mode' => 'HTML',
            'disable_web_page_preview' => true,
        ];
        if ($inlineKeyboard !== []) {
            $payload['reply_markup'] = ['inline_keyboard' => $inlineKeyboard];
        }

        $url = "https://api.telegram.org/bot{$token}/sendMessage";
        $res = $this->http->request('POST', $url, [
            'Content-Type' => 'application/json',
        ], json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR), 4);

        $decoded = json_decode($res['body'], true);
        if ($res['status'] >= 200 && $res['status'] < 300 && is_array($decoded) && !empty($decoded['ok'])) {
            return [
                'ok' => true,
                'status' => 'sent',
                'message_id' => (string) ($decoded['result']['message_id'] ?? ''),
                'error' => null,
            ];
        }

        return [
            'ok' => false,
            'status' => 'failed',
            'message_id' => null,
            'error' => $res['error'] ?: ($decoded['description'] ?? $res['body'] ?: 'Telegram API error'),
        ];
    }

    /**
     * Process an incoming Telegram Bot webhook update (/start, /status, /mycases, /unlink).
     *
     * @param array<string, mixed> $update
     * @return array{handled: bool, reply_text: string}
     */
    public function handleUpdate(array $update): array
    {
        $message = $update['message'] ?? null;
        if (!is_array($message)) {
            return ['handled' => false, 'reply_text' => ''];
        }

        $chatId = (string) ($message['chat']['id'] ?? '');
        $username = (string) ($message['from']['username'] ?? '');
        $text = trim((string) ($message['text'] ?? ''));
        if ($chatId === '' || $text === '') {
            return ['handled' => false, 'reply_text' => ''];
        }

        $appUrl = rtrim(Env::get('APP_URL', 'https://ambo-cms.vercel.app'), '/');

        if (preg_match('/^\/start(?:\s+([A-Za-z0-9_-]+))?/i', $text, $m)) {
            $token = $m[1] ?? '';
            if ($token === '') {
                $reply = "<b>Welcome to Ambo University CMS Bot</b>\n\n"
                    . "Link your portal account from your profile menu in the web app, or use:\n"
                    . "• <code>/status AMB-XXXX-XXXX</code> — Where a case is and when it is due\n"
                    . "• <code>/mycases</code> — View your active cases\n"
                    . "• <code>/unlink</code> — Disconnect notifications";
                $this->sendMessage($chatId, $reply);
                return ['handled' => true, 'reply_text' => $reply];
            }

            $linked = $this->consumeLinkToken($token, $chatId, $username);
            if ($linked === null) {
                $reply = "⚠️ This link token is invalid or expired. Please generate a fresh Telegram link from your Ambo CMS profile.";
                $this->sendMessage($chatId, $reply);
                return ['handled' => true, 'reply_text' => $reply];
            }

            $reply = "✅ <b>Account Linked!</b>\n"
                . "Name: " . htmlspecialchars($linked['full_name'], ENT_QUOTES, 'UTF-8') . "\n"
                . "Role: " . StatusText::role($linked['role']) . "\n\n"
                . "You will now get updates on your cases here.";
            $this->sendMessage($chatId, $reply, [
                [['text' => 'Open Ambo CMS Portal', 'url' => $appUrl]],
            ]);
            return ['handled' => true, 'reply_text' => $reply];
        }

        if (preg_match('/^\/status\s+(.{3,20})$/i', $text, $m)) {
            $cid = ComplaintStateMachine::normalizeReference($m[1]);
            if (!preg_match('/^[A-Z0-9-]{3,20}$/', $cid)) {
                $reply = 'Send <code>/status</code> followed by your case reference, e.g. <code>/status AMB-XXXX-XXXX</code>.';
                $this->sendMessage($chatId, $reply);
                return ['handled' => true, 'reply_text' => $reply];
            }
            $reply = $this->buildStatusReply($cid, $chatId);
            $this->sendMessage($chatId, $reply, [
                [['text' => "Track {$cid}", 'url' => "{$appUrl}/track_complaint.html?id={$cid}"]],
            ]);
            return ['handled' => true, 'reply_text' => $reply];
        }

        if (preg_match('/^\/mycases/i', $text)) {
            $reply = $this->buildMyCasesReply($chatId);
            $this->sendMessage($chatId, $reply, [
                [['text' => 'Open Tracking Portal', 'url' => "{$appUrl}/track_complaint.html"]],
            ]);
            return ['handled' => true, 'reply_text' => $reply];
        }

        if (preg_match('/^\/unlink/i', $text)) {
            if ($this->pdo instanceof PDO) {
                $stmt = $this->pdo->prepare('UPDATE profiles SET telegram_chat_id = NULL, telegram_username = NULL WHERE telegram_chat_id = :cid');
                $stmt->execute(['cid' => $chatId]);
            }
            $reply = "🔕 Your Telegram notifications have been unlinked from Ambo CMS.";
            $this->sendMessage($chatId, $reply);
            return ['handled' => true, 'reply_text' => $reply];
        }

        $help = "Available commands:\n• <code>/status AMB-XXXX-XXXX</code>\n• <code>/mycases</code>\n• <code>/unlink</code>";
        $this->sendMessage($chatId, $help);
        return ['handled' => true, 'reply_text' => $help];
    }

    /**
     * @return array{id: string, full_name: string, role: string}|null
     */
    private function consumeLinkToken(string $token, string $chatId, string $username): ?array
    {
        if (!$this->pdo instanceof PDO) {
            return null;
        }

        $stmt = $this->pdo->prepare(
            'SELECT t.user_uuid, p.full_name, p.role
             FROM telegram_link_tokens t
             JOIN profiles p ON p.id = t.user_uuid
             WHERE t.token = :tok AND t.used_at IS NULL AND t.expires_at > now()
             LIMIT 1'
        );
        $stmt->execute(['tok' => $token]);
        $row = $stmt->fetch();
        if (!is_array($row)) {
            return null;
        }

        $this->pdo->beginTransaction();
        try {
            $upToken = $this->pdo->prepare('UPDATE telegram_link_tokens SET used_at = now() WHERE token = :tok');
            $upToken->execute(['tok' => $token]);

            $upProf = $this->pdo->prepare('UPDATE profiles SET telegram_chat_id = :cid, telegram_username = :uname WHERE id = :uid');
            $upProf->execute([
                'cid' => $chatId,
                'uname' => $username !== '' ? $username : null,
                'uid' => $row['user_uuid'],
            ]);
            $this->pdo->commit();
        } catch (\Throwable $e) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            return null;
        }

        return [
            'id' => (string) $row['user_uuid'],
            'full_name' => (string) $row['full_name'],
            'role' => (string) $row['role'],
        ];
    }

    private function buildStatusReply(string $complaintId, string $chatId): string
    {
        if (!$this->pdo instanceof PDO) {
            return "Database connection unavailable.";
        }

        $profStmt = $this->pdo->prepare('SELECT id, role, full_name, institutional_id FROM profiles WHERE telegram_chat_id = :cid LIMIT 1');
        $profStmt->execute(['cid' => $chatId]);
        $user = $profStmt->fetch();
        if (!is_array($user)) {
            return "🔒 Please link your Ambo CMS account first via the web portal before checking case details.";
        }

        $stmt = $this->pdo->prepare('SELECT * FROM complaints WHERE id = :id LIMIT 1');
        $stmt->execute(['id' => $complaintId]);
        $c = $stmt->fetch();
        // Same answer for "doesn't exist" and "not yours", so case IDs can't be probed.
        if (!is_array($c) || !AccessPolicy::canView(self::policyUser($user), $c)) {
            return "Case <code>{$complaintId}</code> was not found.";
        }

        $safe = ComplaintStateMachine::redactForRole($c, (string) $user['role']);
        $role = (string) $user['role'];
        $due = StatusText::deadline(isset($safe['sla_due_at']) ? (string) $safe['sla_due_at'] : null);
        $sealedLine = !empty($safe['is_identity_sealed']) ? "🔒 Identity sealed\n" : '';

        return "📋 <b>{$safe['id']}</b>\n"
            . $sealedLine
            . "Type: " . StatusText::track((string) $safe['track']) . "\n"
            . "Status: <b>" . htmlspecialchars(StatusText::status((string) $safe['status'], $role), ENT_QUOTES, 'UTF-8') . "</b>\n"
            . "Department: " . htmlspecialchars((string) $safe['department'], ENT_QUOTES, 'UTF-8') . "\n"
            . ($due !== null ? "Response due by: {$due}" : 'No response deadline (case closed)');
    }

    private function buildMyCasesReply(string $chatId): string
    {
        if (!$this->pdo instanceof PDO) {
            return "Database connection unavailable.";
        }

        $profStmt = $this->pdo->prepare('SELECT id, role, full_name, institutional_id FROM profiles WHERE telegram_chat_id = :cid LIMIT 1');
        $profStmt->execute(['cid' => $chatId]);
        $user = $profStmt->fetch();
        if (!is_array($user)) {
            return "🔒 Your Telegram account is not linked yet. Open Ambo CMS -> Profile -> Connect Telegram.";
        }

        $role = (string) $user['role'];
        if ($role === 'student') {
            $stmt = $this->pdo->prepare('SELECT * FROM complaints WHERE student_uuid = :uid OR student_id = :sid ORDER BY created_at DESC LIMIT 50');
            $stmt->execute(['uid' => $user['id'], 'sid' => $user['institutional_id']]);
        } elseif ($role === 'teacher') {
            $stmt = $this->pdo->prepare("SELECT * FROM complaints WHERE (assigned_teacher_uuid = :uid OR assigned_teacher = :tname) AND track <> 'disciplinary' AND severity <> 'serious' ORDER BY created_at DESC LIMIT 50");
            $stmt->execute(['uid' => $user['id'], 'tname' => $user['full_name']]);
        } else {
            $stmt = $this->pdo->query("SELECT * FROM complaints WHERE status NOT IN ('resolved', 'declined') ORDER BY created_at DESC LIMIT 200");
        }

        $rows = $stmt ? $stmt->fetchAll() : [];
        $policyUser = self::policyUser($user);
        $rows = array_slice(array_values(array_filter($rows, static fn (array $r): bool => AccessPolicy::canView($policyUser, $r))), 0, 5);
        if ($rows === []) {
            return "You have no open cases right now.";
        }

        $lines = ['<b>Your open cases</b>'];
        foreach ($rows as $row) {
            $title = htmlspecialchars(mb_substr((string) $row['title'], 0, 48), ENT_QUOTES, 'UTF-8');
            $label = htmlspecialchars(StatusText::status((string) $row['status'], $role), ENT_QUOTES, 'UTF-8');
            $lines[] = "• <code>{$row['id']}</code> — {$title}\n   <i>{$label}</i>";
        }
        $lines[] = "\nSend <code>/status</code> and a reference for details.";

        return implode("\n", $lines);
    }

    /**
     * Profiles store the display name as full_name; AccessPolicy expects name.
     *
     * @param array<string, mixed> $profile
     * @return array<string, mixed>
     */
    private static function policyUser(array $profile): array
    {
        return [
            'id' => $profile['id'] ?? null,
            'role' => $profile['role'] ?? '',
            'name' => $profile['full_name'] ?? null,
            'institutional_id' => $profile['institutional_id'] ?? null,
        ];
    }
}
