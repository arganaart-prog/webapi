<?php

namespace App\Services\AI;

use App\Models\Conversation;
use App\Models\Message;

interface AIServiceInterface
{
    /**
     * Process incoming customer message and generate AI response
     */
    public function processCustomerMessage(Message $customerMessage, Conversation $conversation): Message;

    /**
     * Generate AI response based on conversation context
     */
    public function generateResponse(Conversation $conversation, string $userMessage, array $context = []): string;

    /**
     * Classify intent of customer message
     */
    public function classifyIntent(string $message): array;

    /**
     * Extract entities from customer message
     */
    public function extractEntities(string $message, array $availableProducts = []): array;

    /**
     * Check if message requires human escalation
     */
    public function requiresHumanEscalation(string $message, array $context = []): bool;

    /**
     * Generate product catalog response
     */
    public function generateCatalogResponse(string $category, array $products): string;

    /**
     * Generate stock inquiry message for partner
     */
    public function generateStockInquiryMessage(array $productData, array $partnerData, array $customerData): string;

    /**
     * Parse partner response to stock inquiry
     */
    public function parsePartnerResponse(string $partnerResponse): array;

    /**
     * Generate order confirmation message
     */
    public function generateOrderConfirmationMessage(array $orderData, array $customerData): string;

    /**
     * Get conversation context summary
     */
    public function getContextSummary(Conversation $conversation): string;

    /**
     * Validate AI response before sending
     */
    public function validateResponse(string $response): bool;
}