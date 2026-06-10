<?php
// ============================================================
// BuildingOps — OpenAI API Helper
// Ready for future AI feature enhancements
// ============================================================

/**
 * Get the OpenAI API key for a property.
 * Falls back to global config if per-property key not set.
 */
function getOpenAIKey(int $propertyId): ?string {
    try {
        $db = getDB();
        // Try per-property key first
        $stmt = $db->prepare("SELECT openai_api_key FROM properties WHERE id = ?");
        $stmt->execute([$propertyId]);
        $row = $stmt->fetch();
        if (!empty($row['openai_api_key'])) {
            return $row['openai_api_key'];
        }
    } catch (Exception $e) {
        error_log("OpenAI key fetch error: " . $e->getMessage());
    }
    return null; // No key configured
}

/**
 * Check if an AI feature is enabled for a property.
 */
function isAIFeatureEnabled(int $propertyId, string $feature): bool {
    try {
        $db = getDB();
        $stmt = $db->prepare("SELECT enabled FROM ai_settings WHERE property_id = ? AND feature = ?");
        $stmt->execute([$propertyId, $feature]);
        $row = $stmt->fetch();
        return (bool)($row['enabled'] ?? false);
    } catch (Exception $e) {
        return false;
    }
}

/**
 * Send a chat completion request to OpenAI.
 *
 * @param int    $propertyId  Used to look up the API key
 * @param array  $messages    OpenAI messages array [['role'=>'user','content'=>'...']]
 * @param string $model       Model to use (default gpt-4o-mini)
 * @param int    $maxTokens   Max tokens in response
 * @return string|null        The assistant's reply, or null on failure
 *
 * FUTURE USE CASES:
 *   - Visitor registration via WhatsApp chat
 *   - Complaint auto-classification
 *   - Announcement drafting assistant
 *   - Guardhouse AI query answering
 */
function openAIChat(int $propertyId, array $messages, string $model = 'gpt-4o-mini', int $maxTokens = 500): ?string {
    $apiKey = getOpenAIKey($propertyId);
    if (!$apiKey) {
        error_log("OpenAI: No API key configured for property $propertyId");
        return null;
    }

    $payload = [
        'model'      => $model,
        'messages'   => $messages,
        'max_tokens' => $maxTokens,
    ];

    $ch = curl_init('https://api.openai.com/v1/chat/completions');
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_POST           => true,
        CURLOPT_POSTFIELDS     => json_encode($payload),
        CURLOPT_HTTPHEADER     => [
            'Content-Type: application/json',
            'Authorization: Bearer ' . $apiKey,
        ],
        CURLOPT_TIMEOUT        => 30,
    ]);

    $response = curl_exec($ch);
    $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);

    if ($httpCode !== 200 || !$response) {
        error_log("OpenAI API error: HTTP $httpCode — $response");
        return null;
    }

    $data = json_decode($response, true);
    return $data['choices'][0]['message']['content'] ?? null;
}

/**
 * Classify a complaint category using OpenAI.
 * FUTURE: auto-tag complaints when submitted.
 */
function classifyComplaint(int $propertyId, string $title, string $description): string {
    if (!isAIFeatureEnabled($propertyId, 'complaint_classifier')) {
        return 'general';
    }

    $reply = openAIChat($propertyId, [
        ['role' => 'system', 'content' => 'You are a property management assistant. Classify the complaint into one of: lift, plumbing, electrical, cleanliness, noise, security, parking, facilities, general. Reply with just the category word.'],
        ['role' => 'user',   'content' => "Title: $title\nDescription: $description"],
    ]);

    $valid = ['lift','plumbing','electrical','cleanliness','noise','security','parking','facilities','general'];
    $reply = strtolower(trim($reply ?? 'general'));
    return in_array($reply, $valid) ? $reply : 'general';
}

/**
 * Generate a visitor pass summary message for WhatsApp.
 * FUTURE: send this via WhatsApp Business API after pass creation.
 */
function generateVisitorPassMessage(array $visitor, string $approvalCode): string {
    $date = date('d M Y', strtotime($visitor['visit_date']));
    $time = !empty($visitor['expected_arrival']) ? date('h:i A', strtotime($visitor['expected_arrival'])) : 'Any time';
    return "🏠 *BuildingOps Visitor Pass*\n\n"
         . "Visitor: {$visitor['full_name']}\n"
         . "Date: $date\n"
         . "Time: $time\n"
         . "Pass Code: *$approvalCode*\n\n"
         . "Show this code at the guardhouse.";
}
