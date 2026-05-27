<?php

namespace App\Http\Controllers\Api;

use Illuminate\Http\Request;
use App\Http\Controllers\Controller;
use App\Models\Donation;
use App\Models\Donor;
use App\Models\Subscription;
use App\Mail\DonationNotification;
use App\Mail\DonationCertificate;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;
use Razorpay\Api\Api;
use Razorpay\Api\Errors\SignatureVerificationError;
use Barryvdh\DomPDF\Facade\Pdf;

class DonationController extends Controller
{
     private $razorpay;

    public function __construct()
    {
        try {
            $this->razorpay = new Api(
                config('services.razorpay.key'),
                config('services.razorpay.secret')
            );
        } catch (\Exception $e) {
            Log::error('Razorpay initialization failed: ' . $e->getMessage());
        }
    }

    /**
     * Get all donations with optional relationships
     */
    public function index()
    {
        try {
            // Fetch donations with optional donor relationship
            $donations = Donation::query()
                ->when(DB::getSchemaBuilder()->hasColumn('donations', 'donor_id'), function ($query) {
                    return $query->with('donor:id,unique_id,name,email,phone');
                })
                ->orderBy('created_at', 'desc')
                ->get();

            return response()->json([
                'success' => true,
                'data' => $donations
            ]);
        } catch (\Exception $e) {
            Log::error('Get donations error: ' . $e->getMessage(), [
                'trace' => $e->getTraceAsString()
            ]);
            return response()->json([
                'success' => false,
                'message' => 'Failed to fetch donations: ' . $e->getMessage()
            ], 500);
        }
    }

    /**
     * Create Razorpay order for one-time donation
     */
    public function createOrder(Request $request)
    {
        try {
            Log::info('Create order request received', $request->all());

            $validated = $request->validate([
                'name' => 'required|string|max:255',
                'phone' => 'required|string|max:20',
                'email' => 'required|email|max:255',
                'amount' => 'required|numeric|min:50',
                'cause' => 'required|string',
                'causeCode' => 'required|string',
                'address' => 'required|string|max:255',
                'pan' => 'nullable|string|max:10',
                'frequency' => 'required|string|in:one-time',
                'want80G' => 'boolean'
            ]);

            if ($validated['want80G'] && $validated['amount'] < 2000) {
                return response()->json([
                    'success' => false,
                    'message' => 'Minimum amount for 80G benefit is ₹2000'
                ], 400);
            }

            if ($validated['want80G'] && empty($validated['pan'])) {
                return response()->json([
                    'success' => false,
                    'message' => 'PAN is required for 80G benefit'
                ], 400);
            }

            if (!$this->razorpay) {
                Log::error('Razorpay not initialized');
                return response()->json([
                    'success' => false,
                    'message' => 'Payment gateway configuration error'
                ], 500);
            }

            $order = $this->razorpay->order->create([
                'receipt' => 'donation_' . uniqid(),
                'amount' => $validated['amount'] * 100,
                'currency' => 'INR',
                'notes' => [
                    'donor_name' => $validated['name'],
                    'donor_email' => $validated['email'],
                    'donor_phone' => $validated['phone'],
                    'cause' => $validated['cause'],
                    'cause_code' => $validated['causeCode'],
                    'want_80g' => $validated['want80G'] ? 'yes' : 'no',
                    'pan' => $validated['pan'] ?? '',
                    'address' => $validated['address']
                ]
            ]);

            Log::info('Razorpay order created successfully', ['order_id' => $order['id']]);
            
            $tempDonation = [
                'order_id' => $order['id'],
                'name' => $validated['name'],
                'phone' => $validated['phone'],
                'email' => $validated['email'],
                'amount' => $validated['amount'],
                'cause' => $validated['cause'],
                'cause_code' => $validated['causeCode'],
                'address' => $validated['address'],
                'pan' => $validated['pan'],
                'frequency' => 'one-time',
                'want_80g' => $validated['want80G'],
                'created_at' => now()
            ];

            cache()->put("temp_donation_{$order['id']}", $tempDonation, now()->addMinutes(30));

            return response()->json([
                'success' => true,
                'data' => [
                    'order_id' => $order['id'],
                    'amount' => $order['amount'],
                    'currency' => $order['currency']
                ]
            ]);

        } catch (ValidationException $e) {
            Log::error('Validation error in createOrder', ['errors' => $e->errors()]);
            return response()->json([
                'success' => false,
                'message' => 'Validation failed',
                'errors' => $e->errors()
            ], 422);
        } catch (\Exception $e) {
            Log::error('Razorpay order creation failed: ' . $e->getMessage(), [
                'trace' => $e->getTraceAsString()
            ]);

            $message = str_contains(strtolower($e->getMessage()), 'authentication failed')
                ? 'Razorpay authentication failed. Please check the backend Razorpay key ID and secret.'
                : 'Failed to create order. Please try again.';

            return response()->json([
                'success' => false,
                'message' => $message
            ], 500);
        }
    }

    /**
     * Create Razorpay subscription for recurring donations
     */
    public function createSubscription(Request $request)
    {
        try {
            Log::info('Create subscription request received', $request->all());

            $validated = $request->validate([
                'name' => 'required|string|max:255',
                'phone' => 'required|string|max:20',
                'email' => 'required|email|max:255',
                'amount' => 'required|numeric|min:50',
                'cause' => 'required|string',
                'causeCode' => 'required|string',
                'address' => 'required|string|max:255',
                'pan' => 'nullable|string|max:10',
                'frequency' => 'required|string|in:monthly,quarterly,yearly',
                'want80G' => 'boolean'
            ]);

            if ($validated['want80G'] && $validated['amount'] < 2000) {
                return response()->json([
                    'success' => false,
                    'message' => 'Minimum amount for 80G benefit is ₹2000'
                ], 400);
            }

            if ($validated['want80G'] && empty($validated['pan'])) {
                return response()->json([
                    'success' => false,
                    'message' => 'PAN is required for 80G benefit'
                ], 400);
            }

            if (!$this->razorpay) {
                Log::error('Razorpay not initialized for subscription');
                return response()->json([
                    'success' => false,
                    'message' => 'Payment gateway configuration error'
                ], 500);
            }

            $intervalMapping = [
                'monthly' => ['interval' => 1, 'period' => 'monthly'],
                'quarterly' => ['interval' => 3, 'period' => 'monthly'],
                'yearly' => ['interval' => 1, 'period' => 'yearly']
            ];

            $interval = $intervalMapping[$validated['frequency']];

            $plan = $this->razorpay->plan->create([
                'period' => $interval['period'],
                'interval' => $interval['interval'],
                'item' => [
                    'name' => "Donation for {$validated['cause']}",
                    'amount' => $validated['amount'] * 100,
                    'currency' => 'INR',
                    'description' => "{$validated['frequency']} donation to {$validated['cause']}"
                ],
                'notes' => [
                    'cause' => $validated['cause'],
                    'cause_code' => $validated['causeCode'],
                    'frequency' => $validated['frequency']
                ]
            ]);

            $subscription = $this->razorpay->subscription->create([
                'plan_id' => $plan['id'],
                'customer_notify' => 1,
                'quantity' => 1,
                'total_count' => 120,
                'notes' => [
                    'donor_name' => $validated['name'],
                    'donor_email' => $validated['email'],
                    'donor_phone' => $validated['phone'],
                    'cause' => $validated['cause'],
                    'cause_code' => $validated['causeCode'],
                    'want_80g' => $validated['want80G'] ? 'yes' : 'no',
                    'pan' => $validated['pan'] ?? '',
                    'address' => $validated['address'],
                    'frequency' => $validated['frequency']
                ]
            ]);

            Log::info('Razorpay subscription created successfully', ['subscription_id' => $subscription['id']]);

            $tempSubscription = [
                'subscription_id' => $subscription['id'],
                'plan_id' => $plan['id'],
                'name' => $validated['name'],
                'phone' => $validated['phone'],
                'email' => $validated['email'],
                'amount' => $validated['amount'],
                'cause' => $validated['cause'],
                'cause_code' => $validated['causeCode'],
                'address' => $validated['address'],
                'pan' => $validated['pan'],
                'frequency' => $validated['frequency'],
                'want_80g' => $validated['want80G'],
                'created_at' => now()
            ];

            cache()->put("temp_subscription_{$subscription['id']}", $tempSubscription, now()->addMinutes(30));

            return response()->json([
                'success' => true,
                'data' => [
                    'subscription_id' => $subscription['id'],
                    'plan_id' => $plan['id']
                ]
            ]);

        } catch (ValidationException $e) {
            Log::error('Validation error in createSubscription', ['errors' => $e->errors()]);
            return response()->json([
                'success' => false,
                'message' => 'Validation failed',
                'errors' => $e->errors()
            ], 422);
        } catch (\Exception $e) {
            Log::error('Razorpay subscription creation failed: ' . $e->getMessage(), [
                'trace' => $e->getTraceAsString()
            ]);

            $message = str_contains(strtolower($e->getMessage()), 'authentication failed')
                ? 'Razorpay authentication failed. Please check the backend Razorpay key ID and secret.'
                : 'Failed to create subscription. Please try again.';

            return response()->json([
                'success' => false,
                'message' => $message
            ], 500);
        }
    }

    /**
     * Find or create donor using id field
     */
    private function findOrCreateDonor($data)
    {
        // Try to find an existing donor by email and phone combination (more reliable than email alone)
        $donor = Donor::where('email', $data['email'])
            ->where('phone', $data['phone'])
            ->first();
        
        // If not found by email+phone, create a new donor
        $isFirstDonation = false;
        
        if (!$donor) {
            $donor = Donor::create([
                'unique_id' => Donor::generateUniqueId(),
                'name' => $data['name'],
                'email' => $data['email'],
                'phone' => $data['phone'] ?: '',
                'address' => $data['address'],
                'pan' => $data['pan'],
                'total_amount' => 0,
                'causes' => [],
                'donation_count' => 0,
                'first_donation_at' => now()
            ]);
            $isFirstDonation = true;
            
            Log::info('New donor created', [
                'donor_id' => $donor->id,
                'email' => $donor->email,
                'unique_id' => $donor->unique_id
            ]);
        } else {
            Log::info('Existing donor found', [
                'donor_id' => $donor->id,
                'email' => $donor->email,
                'unique_id' => $donor->unique_id
            ]);
        }
        
        return ['donor' => $donor, 'isFirstDonation' => $isFirstDonation];
    }

    /**
     * Normalize donation data so verification can safely use either cached data
     * or the payload sent back from the frontend after payment completes.
     */
    private function normalizeDonationData(array $data): array
    {
        return [
            'name' => trim((string) ($data['name'] ?? '')),
            'phone' => trim((string) ($data['phone'] ?? '')),
            'email' => strtolower(trim((string) ($data['email'] ?? ''))),
            'amount' => (float) ($data['amount'] ?? 0),
            'cause' => trim((string) ($data['cause'] ?? '')),
            'cause_code' => trim((string) ($data['cause_code'] ?? ($data['causeCode'] ?? ''))),
            'address' => trim((string) ($data['address'] ?? '')),
            'pan' => filled($data['pan'] ?? null) ? strtoupper(trim((string) $data['pan'])) : null,
            'frequency' => trim((string) ($data['frequency'] ?? 'one-time')),
            'want_80g' => filter_var(
                $data['want_80g'] ?? ($data['want80G'] ?? false),
                FILTER_VALIDATE_BOOLEAN
            ),
        ];
    }

    /**
     * Prefer the original cached checkout data, but fall back to the verified
     * frontend payload if the cache has expired before the donor completes payment.
     */
    private function resolveDonationData(?array $cachedData, array $requestData): array
    {
        $normalizedRequestData = $this->normalizeDonationData($requestData);
        $resolvedData = $cachedData
            ? array_replace($normalizedRequestData, $this->normalizeDonationData($cachedData))
            : $normalizedRequestData;

        Validator::make($resolvedData, [
            'name' => 'required|string|max:255',
            'phone' => 'required|string|max:20',
            'email' => 'required|email|max:255',
            'amount' => 'required|numeric|min:50',
            'cause' => 'required|string|max:255',
            'cause_code' => 'required|string|max:50',
            'address' => 'required|string|max:255',
            'pan' => 'nullable|string|max:20',
            'frequency' => 'required|string|max:50',
            'want_80g' => 'required|boolean',
        ])->validate();

        if ($resolvedData['want_80g'] && $resolvedData['amount'] < 2000) {
            throw ValidationException::withMessages([
                'donation_details.amount' => 'Minimum amount for 80G benefit is Rs. 2000',
            ]);
        }

        if ($resolvedData['want_80g'] && empty($resolvedData['pan'])) {
            throw ValidationException::withMessages([
                'donation_details.pan' => 'PAN is required for 80G benefit',
            ]);
        }

        return $resolvedData;
    }

    private function syncDonorProfile(Donor $donor, array $data): Donor
    {
        if (!empty($data['name'])) {
            $donor->name = $data['name'];
        }

        if (!empty($data['phone']) || empty($donor->phone)) {
            $donor->phone = $data['phone'] ?: '';
        }

        if (!empty($data['address']) || empty($donor->address)) {
            $donor->address = $data['address'] ?: null;
        }

        if (!empty($data['pan']) || empty($donor->pan)) {
            $donor->pan = $data['pan'] ?: null;
        }

        if (!$donor->first_donation_at) {
            $donor->first_donation_at = now();
        }

        if ($donor->isDirty()) {
            $donor->save();
        }

        return $donor;
    }

    private function applyDonationToDonor(Donor $donor, array $data): Donor
    {
        $causes = $donor->causes ?? [];
        $causeCode = $data['cause_code'];

        $causes[$causeCode] = (float) ($causes[$causeCode] ?? 0) + (float) $data['amount'];

        $donor->total_amount = (float) $donor->total_amount + (float) $data['amount'];
        $donor->donation_count = (int) $donor->donation_count + 1;
        $donor->last_donation_at = now();
        $donor->causes = $causes;
        $donor->save();

        return $donor;
    }

    private function getCertificateNumber(Donation $donation, Donor $donor): string
    {
        return sprintf(
            '%s-%s-%s',
            $donor->unique_id,
            $donation->id,
            $donation->created_at->format('Ymd')
        );
    }

    private function ensureCertificate(Donation $donation, Donor $donor): Donation
    {
        $hasStoredCertificate = $donation->certificate
            && Storage::disk('public')->exists($donation->certificate);

        if ($hasStoredCertificate) {
            return $donation;
        }

        $donation->certificate = $this->generateCertificate($donation, $donor);
        $donation->save();

        return $donation;
    }

    private function hasSuccessfulDonationStatus(Donation $donation): bool
    {
        return in_array(
            strtolower((string) $donation->payment_status),
            ['completed', 'paid', 'successful', 'success'],
            true
        );
    }

    private function ensureSuccessfulGatewayPayment($payment, string $fieldKey = 'payment_status'): void
    {
        $status = strtolower((string) ($payment['status'] ?? ''));

        if (!in_array($status, ['captured', 'authorized'], true)) {
            throw ValidationException::withMessages([
                $fieldKey => 'Payment is not successful yet. Certificate will be sent only after successful payment confirmation.',
            ]);
        }
    }

    private function buildDonationResponse(Donation $donation, Donor $donor, bool $isFirstDonation): array
    {
        $donation->loadMissing('donor');

        return [
            'donation' => $donation,
            'donor' => $donor->fresh(),
            'isFirstDonation' => $isFirstDonation,
            'certificate_number' => $this->getCertificateNumber($donation, $donor),
            'certificate_url' => $donation->certificate
                ? asset('storage/' . $donation->certificate)
                : null,
        ];
    }

    /**
     * Generate donation certificate PDF
     */
    private function generateCertificate(Donation $donation, Donor $donor)
    {
        try {
            $pdf = Pdf::loadView('pdfs.donation-certificate', [
                'donation' => $donation,
                'donor' => $donor
            ]);
            
            $filename = 'certificates/donation_' . $donor->unique_id . '_' . $donation->id . '_' . time() . '.pdf';
            Storage::disk('public')->put($filename, $pdf->output());
            
            return $filename;
        } catch (\Exception $e) {
            Log::error('Certificate generation failed: ' . $e->getMessage());
            throw $e;
        }
    }

    /**
     * Generate donation invoice PDF
     */
    private function generateInvoice(Donation $donation, Donor $donor)
    {
        try {
            $pdf = Pdf::loadView('pdfs.donation-invoice', [
                'donation' => $donation,
                'donor' => $donor,
            ]);

            $filename = 'invoices/donation_' . $donor->unique_id . '_' . $donation->id . '_' . time() . '.pdf';
            Storage::disk('public')->put($filename, $pdf->output());

            return $filename;
        } catch (\Exception $e) {
            Log::error('Donation invoice generation failed: ' . $e->getMessage(), [
                'donation_id' => $donation->id,
                'donor_id' => $donor->id,
            ]);
            throw $e;
        }
    }

    /**
     * Send donation thank-you email with attachments without breaking payment confirmation.
     */
    private function sendDonationReceipt(Donation $donation, Donor $donor, bool $isFirstDonation = false): void
    {
        try {
            if (!$this->hasSuccessfulDonationStatus($donation)) {
                Log::info('Skipping donation receipt email because payment is not successful', [
                    'donation_id' => $donation->id,
                    'payment_status' => $donation->payment_status,
                ]);

                return;
            }

            $invoicePath = $this->generateInvoice($donation, $donor);

            Mail::to($donor->email)->send(
                new DonationCertificate(
                    $donation,
                    $donor,
                    $donation->certificate,
                    $isFirstDonation,
                    $invoicePath
                )
            );
        } catch (\Exception $e) {
            Log::error('Donation receipt email failed: ' . $e->getMessage(), [
                'donation_id' => $donation->id,
                'donor_id' => $donor->id,
                'email' => $donor->email,
            ]);
        }
    }

    /**
     * Verify one-time payment
     */
    public function verifyPayment(Request $request)
    {
        try {
            $validated = $request->validate([
                'razorpay_order_id' => 'required|string',
                'razorpay_payment_id' => 'required|string',
                'razorpay_signature' => 'required|string',
                'donation_details' => 'required|array'
            ]);

            $attributes = [
                'razorpay_order_id' => $validated['razorpay_order_id'],
                'razorpay_payment_id' => $validated['razorpay_payment_id'],
                'razorpay_signature' => $validated['razorpay_signature']
            ];

            $this->razorpay->utility->verifyPaymentSignature($attributes);

            $tempDonation = cache("temp_donation_{$validated['razorpay_order_id']}");
            $donationData = $this->resolveDonationData(
                $tempDonation,
                $validated['donation_details']
            );

            $payment = $this->razorpay->payment->fetch($validated['razorpay_payment_id']);
            $this->ensureSuccessfulGatewayPayment($payment);

            $existingDonation = Donation::with('donor')
                ->where('razorpay_payment_id', $validated['razorpay_payment_id'])
                ->first();

            if ($existingDonation) {
                $donor = $existingDonation->donor ?: $this->findOrCreateDonor($donationData)['donor'];
                $this->syncDonorProfile($donor, $donationData);

                $hadCertificate = $existingDonation->certificate
                    && Storage::disk('public')->exists($existingDonation->certificate);

                $existingDonation = $this->ensureCertificate($existingDonation, $donor);

                if (!$hadCertificate) {
                    $this->sendDonationReceipt($existingDonation, $donor, false);
                }

                cache()->forget("temp_donation_{$validated['razorpay_order_id']}");

                return response()->json([
                    'success' => true,
                    'message' => 'Payment already verified',
                    'data' => $this->buildDonationResponse($existingDonation, $donor, false),
                ]);
            }

            // Use database transaction to ensure atomicity
            return DB::transaction(function() use ($validated, $donationData, $payment) {
                $donorResult = $this->findOrCreateDonor($donationData);
                $donor = $donorResult['donor'];
                $isFirstDonation = $donorResult['isFirstDonation'];
                $this->syncDonorProfile($donor, $donationData);

                // Create donation using donor's id
                $donation = Donation::create([
                    'donor_id' => $donor->id,
                    'name' => $donationData['name'],
                    'phone' => $donationData['phone'],
                    'email' => $donationData['email'],
                    'amount' => $donationData['amount'],
                    'cause' => $donationData['cause'],
                    'cause_code' => $donationData['cause_code'],
                    'address' => $donationData['address'],
                    'pan' => $donationData['pan'],
                    'frequency' => 'one-time',
                    'want_80g' => $donationData['want_80g'],
                    'razorpay_order_id' => $validated['razorpay_order_id'],
                    'razorpay_payment_id' => $validated['razorpay_payment_id'],
                    'payment_status' => 'completed',
                    'payment_method' => $payment['method'] ?? 'unknown',
                    'paid_at' => now()
                ]);

                $donor = $this->applyDonationToDonor($donor, $donationData);
                $donation = $this->ensureCertificate($donation, $donor);

                $this->sendDonationReceipt($donation, $donor, $isFirstDonation);

                cache()->forget("temp_donation_{$validated['razorpay_order_id']}");

                return response()->json([
                    'success' => true,
                    'message' => 'Payment verified successfully',
                    'data' => $this->buildDonationResponse($donation, $donor, $isFirstDonation)
                ]);
            });

        } catch (ValidationException $e) {
            Log::error('Payment verification validation failed', [
                'errors' => $e->errors(),
            ]);

            return response()->json([
                'success' => false,
                'message' => 'Validation failed',
                'errors' => $e->errors(),
            ], 422);
        } catch (SignatureVerificationError $e) {
            Log::error('Payment signature verification failed: ' . $e->getMessage());
            return response()->json([
                'success' => false,
                'message' => 'Payment verification failed'
            ], 400);
        } catch (\Exception $e) {
            Log::error('Payment verification error: ' . $e->getMessage(), [
                'trace' => $e->getTraceAsString()
            ]);
            return response()->json([
                'success' => false,
                'message' => 'Payment verification failed: ' . $e->getMessage()
            ], 500);
        }
    }

    /**
     * Verify subscription payment
     */
    public function verifySubscription(Request $request)
    {
        try {
            $validated = $request->validate([
                'razorpay_payment_id' => 'required|string',
                'razorpay_subscription_id' => 'required|string',
                'razorpay_signature' => 'required|string',
                'donation_details' => 'required|array'
            ]);

            $attributes = [
                'razorpay_payment_id' => $validated['razorpay_payment_id'],
                'razorpay_subscription_id' => $validated['razorpay_subscription_id'],
                'razorpay_signature' => $validated['razorpay_signature']
            ];

            $this->razorpay->utility->verifyPaymentSignature($attributes);

            $tempSubscription = cache("temp_subscription_{$validated['razorpay_subscription_id']}");
            $subscriptionData = $this->resolveDonationData(
                $tempSubscription,
                $validated['donation_details']
            );

            $payment = $this->razorpay->payment->fetch($validated['razorpay_payment_id']);
            $this->ensureSuccessfulGatewayPayment($payment);
            $subscription = $this->razorpay->subscription->fetch($validated['razorpay_subscription_id']);

            $existingDonation = Donation::with(['donor', 'subscription'])
                ->where('razorpay_payment_id', $validated['razorpay_payment_id'])
                ->first();

            if ($existingDonation) {
                $donor = $existingDonation->donor ?: $this->findOrCreateDonor($subscriptionData)['donor'];
                $this->syncDonorProfile($donor, $subscriptionData);

                $hadCertificate = $existingDonation->certificate
                    && Storage::disk('public')->exists($existingDonation->certificate);

                $existingDonation = $this->ensureCertificate($existingDonation, $donor);

                if (!$hadCertificate) {
                    $this->sendDonationReceipt($existingDonation, $donor, false);
                }

                $subscriptionRecord = $existingDonation->subscription
                    ?: Subscription::where('razorpay_subscription_id', $validated['razorpay_subscription_id'])->first();

                cache()->forget("temp_subscription_{$validated['razorpay_subscription_id']}");

                return response()->json([
                    'success' => true,
                    'message' => 'Subscription already verified',
                    'data' => array_merge(
                        [
                            'subscription' => $subscriptionRecord,
                            'first_payment' => $existingDonation,
                        ],
                        $this->buildDonationResponse($existingDonation, $donor, false)
                    ),
                ]);
            }

            // Use database transaction for atomicity
            return DB::transaction(function() use ($validated, $subscriptionData, $payment, $subscription, $tempSubscription) {
                $donorResult = $this->findOrCreateDonor($subscriptionData);
                $donor = $donorResult['donor'];
                $isFirstDonation = $donorResult['isFirstDonation'];
                $this->syncDonorProfile($donor, $subscriptionData);

                // Create subscription record
                $subscriptionRecord = Subscription::updateOrCreate([
                    'razorpay_subscription_id' => $validated['razorpay_subscription_id'],
                ], [
                    'donor_id' => $donor->id,
                    'name' => $subscriptionData['name'],
                    'phone' => $subscriptionData['phone'],
                    'email' => $subscriptionData['email'],
                    'amount' => $subscriptionData['amount'],
                    'cause' => $subscriptionData['cause'],
                    'cause_code' => $subscriptionData['cause_code'],
                    'address' => $subscriptionData['address'],
                    'pan' => $subscriptionData['pan'],
                    'frequency' => $subscriptionData['frequency'],
                    'want_80g' => $subscriptionData['want_80g'],
                    'razorpay_plan_id' => $tempSubscription['plan_id'] ?? null,
                    'status' => $subscription['status'],
                    'next_payment_at' => $subscription['current_end'] ?? null
                ]);

                // Create first donation record
                $donation = Donation::create([
                    'donor_id' => $donor->id,
                    'name' => $subscriptionData['name'],
                    'phone' => $subscriptionData['phone'],
                    'email' => $subscriptionData['email'],
                    'amount' => $subscriptionData['amount'],
                    'cause' => $subscriptionData['cause'],
                    'cause_code' => $subscriptionData['cause_code'],
                    'address' => $subscriptionData['address'],
                    'pan' => $subscriptionData['pan'],
                    'frequency' => $subscriptionData['frequency'],
                    'want_80g' => $subscriptionData['want_80g'],
                    'razorpay_payment_id' => $validated['razorpay_payment_id'],
                    'razorpay_subscription_id' => $validated['razorpay_subscription_id'],
                    'subscription_id' => $subscriptionRecord->id,
                    'payment_status' => 'completed',
                    'payment_method' => $payment['method'] ?? 'unknown',
                    'paid_at' => now()
                ]);

                $donor = $this->applyDonationToDonor($donor, $subscriptionData);
                $donation = $this->ensureCertificate($donation, $donor);

                $this->sendDonationReceipt($donation, $donor, $isFirstDonation);

                cache()->forget("temp_subscription_{$validated['razorpay_subscription_id']}");

                return response()->json([
                    'success' => true,
                    'message' => 'Subscription verified successfully',
                    'data' => array_merge(
                        [
                            'subscription' => $subscriptionRecord,
                            'first_payment' => $donation,
                        ],
                        $this->buildDonationResponse($donation, $donor, $isFirstDonation)
                    )
                ]);
            });

        } catch (ValidationException $e) {
            Log::error('Subscription verification validation failed', [
                'errors' => $e->errors(),
            ]);

            return response()->json([
                'success' => false,
                'message' => 'Validation failed',
                'errors' => $e->errors(),
            ], 422);
        } catch (SignatureVerificationError $e) {
            Log::error('Subscription signature verification failed: ' . $e->getMessage());
            return response()->json([
                'success' => false,
                'message' => 'Subscription verification failed'
            ], 400);
        } catch (\Exception $e) {
            Log::error('Subscription verification error: ' . $e->getMessage(), [
                'trace' => $e->getTraceAsString()
            ]);
            return response()->json([
                'success' => false,
                'message' => 'Subscription verification failed: ' . $e->getMessage()
            ], 500);
        }
    }

    /**
     * Get all donors with pagination and search (using id field)
     */
    public function getDonors(Request $request)
    {
        try {
            $perPage = max(1, (int)$request->input('per_page', 15));
            $page = max(1, (int)$request->input('page', 1));
            $search = trim($request->input('search', ''));

            // Build base query - group by donor to get unique donors
            $query = Donation::select(
                'donor_id',
                DB::raw('MAX(id) as id'),
                'name',
                'email',
                'phone',
                'address',
                'pan',
                DB::raw('SUM(amount) as total_amount'),
                DB::raw('COUNT(*) as donation_count'),
                DB::raw('MAX(created_at) as last_donation_at'),
                DB::raw('GROUP_CONCAT(DISTINCT cause_code) as causes')
            )
            ->whereNotNull('donor_id')
            ->groupBy('donor_id', 'name', 'email', 'phone', 'address', 'pan');

            // Apply search filter
            if (!empty($search)) {
                $query->where(function($q) use ($search) {
                    $q->where('name', 'LIKE', "%{$search}%")
                      ->orWhere('email', 'LIKE', "%{$search}%")
                      ->orWhere('phone', 'LIKE', "%{$search}%");
                });
            }

            // Order by latest donation
            $query->orderBy('last_donation_at', 'desc');

            // Paginate results
            $donations = $query->paginate($perPage);

            // Transform the data for frontend
            $transformedData = $donations->map(function($item) {
                $causes = [];
                if ($item->causes) {
                    $causeArray = explode(',', $item->causes);
                    foreach ($causeArray as $cause) {
                        $cause = trim($cause);
                        if ($cause) {
                            $causes[$cause] = true;
                        }
                    }
                }

                return [
                    'id' => $item->donor_id,
                    'unique_id' => "DONOR-" . str_pad($item->donor_id, 5, '0', STR_PAD_LEFT),
                    'name' => $item->name ?? 'Unknown',
                    'email' => $item->email ?? '',
                    'phone' => $item->phone ?? '',
                    'address' => $item->address ?? '',
                    'pan' => $item->pan ?? '',
                    'total_amount' => (float)($item->total_amount ?? 0),
                    'donation_count' => (int)($item->donation_count ?? 0),
                    'causes' => $causes,
                    'last_donation_at' => $item->last_donation_at
                ];
            })->values()->all();

            return response()->json([
                'success' => true,
                'data' => [
                    'data' => $transformedData,
                    'current_page' => $donations->currentPage(),
                    'per_page' => $donations->perPage(),
                    'total' => $donations->total(),
                    'last_page' => $donations->lastPage()
                ]
            ]);

        } catch (\Exception $e) {
            Log::error('Get donors error: ' . $e->getMessage(), [
                'trace' => $e->getTraceAsString()
            ]);
            return response()->json([
                'success' => false,
                'message' => 'Failed to fetch donors: ' . $e->getMessage()
            ], 500);
        }
    }


    /**
     * Get donor statistics
     */
      public function getDonorStats()
    {
        try {
            $stats = [
                'total_donors' => DB::table('donations')
                    ->distinct('donor_id')
                    ->whereNotNull('donor_id')
                    ->count('donor_id'),
                'total_donations' => DB::table('donations')
                    ->whereNotNull('donor_id')
                    ->count(),
                'total_amount' => (float)(DB::table('donations')
                    ->whereNotNull('donor_id')
                    ->sum('amount') ?? 0)
            ];

            return response()->json([
                'success' => true,
                'data' => $stats
            ]);

        } catch (\Exception $e) {
            Log::error('Get donor stats error: ' . $e->getMessage());
            return response()->json([
                'success' => false,
                'message' => 'Failed to fetch statistics: ' . $e->getMessage()
            ], 500);
        }
    }

    /**
     * Get certificates for a specific donor
     */
    public function getDonorCertificates(Request $request, $donorId)
    {
        try {
            $donor = Donor::findOrFail($donorId);
            
            // Get all donations with certificates for this donor using id
            $donations = Donation::where('donor_id', $donor->id)
                                ->whereNotNull('certificate')
                                ->orderBy('created_at', 'desc')
                                ->get(['id', 'amount', 'cause', 'cause_code', 'certificate', 'created_at', 'frequency']);

            return response()->json([
                'success' => true,
                'data' => [
                    'donor' => [
                        'id' => $donor->id,
                        'unique_id' => $donor->unique_id,
                        'name' => $donor->name,
                        'email' => $donor->email
                    ],
                    'certificates' => $donations->map(function($donation) {
                        return [
                            'id' => $donation->id,
                            'amount' => $donation->amount,
                            'cause' => $donation->cause,
                            'cause_code' => $donation->cause_code,
                            'frequency' => $donation->frequency,
                            'date' => $donation->created_at->format('d M Y'),
                            'certificate_url' => asset('storage/' . $donation->certificate),
                            'certificate_filename' => basename($donation->certificate)
                        ];
                    })
                ]
            ]);

        } catch (\Exception $e) {
            Log::error('Get donor certificates error: ' . $e->getMessage());
            return response()->json([
                'success' => false,
                'message' => 'Failed to fetch certificates'
            ], 500);
        }
    }

    /**
     * Download a specific certificate
     */
    public function downloadCertificate($donationId)
    {
        try {
            $donation = Donation::findOrFail($donationId);
            
            if (!$donation->certificate) {
                return response()->json([
                    'success' => false,
                    'message' => 'Certificate not found'
                ], 404);
            }

            if (!Storage::disk('public')->exists($donation->certificate)) {
                return response()->json([
                    'success' => false,
                    'message' => 'Certificate file not found'
                ], 404);
            }

            $filePath = Storage::disk('public')->path($donation->certificate);

            return response()->download($filePath, basename($donation->certificate));

        } catch (\Exception $e) {
            Log::error('Download certificate error: ' . $e->getMessage());
            return response()->json([
                'success' => false,
                'message' => 'Failed to download certificate'
            ], 500);
        }
    }

    /**
     * Get cause breakdown
     */
    private function getCauseBreakdown()
    {
        $donors = Donor::all();
        $causeBreakdown = [];

        foreach ($donors as $donor) {
            if ($donor->causes) {
                foreach ($donor->causes as $cause => $amount) {
                    if (!isset($causeBreakdown[$cause])) {
                        $causeBreakdown[$cause] = 0;
                    }
                    $causeBreakdown[$cause] += $amount;
                }
            }
        }

        return $causeBreakdown;
    }

    /**
     * Handle Razorpay webhooks
     */
    public function webhook(Request $request)
    {
        try {
            $payload = $request->getContent();
            $signature = $request->header('X-Razorpay-Signature');
            
            $this->razorpay->utility->verifyWebhookSignature(
                $payload,
                $signature,
                config('services.razorpay.webhook_secret')
            );

            $event = json_decode($payload, true);

            switch ($event['event']) {
                case 'subscription.charged':
                    $this->handleSubscriptionCharged($event);
                    break;
                case 'subscription.cancelled':
                    $this->handleSubscriptionCancelled($event);
                    break;
                case 'subscription.completed':
                    $this->handleSubscriptionCompleted($event);
                    break;
                case 'payment.failed':
                    $this->handlePaymentFailed($event);
                    break;
            }

            return response()->json(['status' => 'ok']);

        } catch (\Exception $e) {
            Log::error('Webhook processing failed: ' . $e->getMessage());
            return response()->json(['error' => 'Webhook processing failed'], 500);
        }
    }

    private function handleSubscriptionCharged($event)
    {
        try {
            $payment = $event['payload']['payment']['entity'];
            $subscription = $event['payload']['subscription']['entity'];

            if (Donation::where('razorpay_payment_id', $payment['id'] ?? null)->exists()) {
                Log::info('Skipping duplicate subscription charge webhook', [
                    'payment_id' => $payment['id'] ?? null,
                    'subscription_id' => $subscription['id'] ?? null,
                ]);

                return;
            }

            $subscriptionRecord = Subscription::where('razorpay_subscription_id', $subscription['id'])->first();
            
            if ($subscriptionRecord && $subscriptionRecord->donor_id) {
                $donor = Donor::find($subscriptionRecord->donor_id);
                
                if ($donor) {
                    DB::transaction(function() use ($subscriptionRecord, $donor, $payment, $subscription) {
                        $webhookDonationData = [
                            'name' => $subscriptionRecord->name,
                            'phone' => $subscriptionRecord->phone,
                            'email' => $subscriptionRecord->email,
                            'amount' => $payment['amount'] / 100,
                            'cause' => $subscriptionRecord->cause,
                            'cause_code' => $subscriptionRecord->cause_code,
                            'address' => $subscriptionRecord->address,
                            'pan' => $subscriptionRecord->pan,
                            'frequency' => $subscriptionRecord->frequency,
                            'want_80g' => $subscriptionRecord->want_80g,
                        ];

                        $this->syncDonorProfile($donor, $webhookDonationData);

                        $donation = Donation::create([
                            'donor_id' => $donor->id,
                            'name' => $subscriptionRecord->name,
                            'phone' => $subscriptionRecord->phone,
                            'email' => $subscriptionRecord->email,
                            'amount' => $payment['amount'] / 100,
                            'cause' => $subscriptionRecord->cause,
                            'cause_code' => $subscriptionRecord->cause_code,
                            'address' => $subscriptionRecord->address,
                            'pan' => $subscriptionRecord->pan,
                            'frequency' => $subscriptionRecord->frequency,
                            'want_80g' => $subscriptionRecord->want_80g,
                            'razorpay_payment_id' => $payment['id'],
                            'razorpay_subscription_id' => $subscription['id'],
                            'subscription_id' => $subscriptionRecord->id,
                            'payment_status' => 'completed',
                            'payment_method' => $payment['method'] ?? 'unknown',
                            'paid_at' => now()
                        ]);

                        $donor = $this->applyDonationToDonor($donor, $webhookDonationData);
                        $donation = $this->ensureCertificate($donation, $donor);

                        $this->sendDonationReceipt($donation, $donor, false);
                        
                        Log::info('Subscription charge processed successfully', [
                            'donation_id' => $donation->id,
                            'payment_id' => $payment['id'],
                        ]);
                    });
                }
            }
        } catch (\Exception $e) {
            Log::error('Subscription charge webhook error: ' . $e->getMessage(), [
                'trace' => $e->getTraceAsString()
            ]);
        }
    }

    private function handleSubscriptionCancelled($event)
    {
        $subscription = $event['payload']['subscription']['entity'];
        
        Subscription::where('razorpay_subscription_id', $subscription['id'])
            ->update(['status' => 'cancelled']);
    }

    private function handleSubscriptionCompleted($event)
    {
        $subscription = $event['payload']['subscription']['entity'];
        
        Subscription::where('razorpay_subscription_id', $subscription['id'])
            ->update(['status' => 'completed']);
    }

    private function handlePaymentFailed($event)
    {
        $payment = $event['payload']['payment']['entity'];
        
        Log::warning('Payment failed', [
            'payment_id' => $payment['id'],
            'amount' => $payment['amount'],
            'email' => $payment['email'] ?? 'unknown'
        ]);
    }

    public function uploadCertificate(Request $request, $id)
    {
        try {
            $request->validate([
                'certificate' => 'required|string',
                'filename' => 'required|string',
                'mimetype' => 'required|string',
            ]);

            $donation = Donation::findOrFail($id);

            if (!$this->hasSuccessfulDonationStatus($donation)) {
                return response()->json([
                    'success' => false,
                    'message' => 'Certificate can be sent only after payment status is completed or successful.',
                ], 400);
            }

            $base64_str = preg_replace('/^data:\w+\/\w+;base64,/', '', $request->certificate);
            $fileData = base64_decode($base64_str);

            $filename = uniqid() . '_' . $request->filename;
            $path = 'certificates/' . $filename;
            Storage::disk('public')->put($path, $fileData);

            $donation->certificate = $path;
            $donation->save();

            $certificateUrl = asset('storage/' . $path);
            Mail::to($donation->email ?? 'user@example.com')->send(
                new DonationNotification($donation, 'certificate', $certificateUrl)
            );

            return response()->json([
                'success' => true,
                'message' => 'Certificate uploaded!',
                'certificate_url' => $certificateUrl
            ]);
        } catch (\Exception $e) {
            Log::error('Upload certificate error: ' . $e->getMessage());
            return response()->json([
                'success' => false,
                'message' => 'Failed to upload certificate'
            ], 500);
        }
    }
}
