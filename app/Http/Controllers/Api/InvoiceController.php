<?php
// filepath: c:\Users\Sunny\Desktop\ngo\server\app\Http\Controllers\Api\InvoiceController.php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Invoice;
use App\Models\Order;
use Illuminate\Http\Request;
use Illuminate\Http\JsonResponse;
use Illuminate\Validation\ValidationException;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Mail;
use Barryvdh\DomPDF\Facade\Pdf;

class InvoiceController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        try {
            $query = Invoice::where('user_id', auth()->id())
                ->with(['order'])
                ->orderBy('created_at', 'desc');

            if ($request->has('status')) {
                $query->where('status', $request->status);
            }

            $invoices = $query->paginate($request->get('per_page', 15));

            return response()->json([
                'success' => true,
                'data' => $invoices
            ]);
        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'Failed to retrieve invoices',
                'error' => $e->getMessage()
            ], 500);
        }
    }

    public function show(Invoice $invoice): JsonResponse
    {
        try {
            // Ensure the invoice belongs to the authenticated user
            if ($invoice->user_id !== auth()->id()) {
                return response()->json([
                    'success' => false,
                    'message' => 'Unauthorized access to invoice'
                ], 403);
            }

            $invoice->load(['order.items.product', 'user']);

            return response()->json([
                'success' => true,
                'data' => $invoice
            ]);
        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'Failed to retrieve invoice',
                'error' => $e->getMessage()
            ], 500);
        }
    }

    public function generateFromOrder(Order $order): JsonResponse
    {
        try {
            // Check if invoice already exists for this order
            if ($order->invoice) {
                return response()->json([
                    'success' => false,
                    'message' => 'Invoice already exists for this order'
                ], 400);
            }

            $invoice = Invoice::create([
                'order_id' => $order->id,
                'user_id' => $order->user_id,
                'subtotal' => $order->subtotal,
                'tax_amount' => $order->tax_amount,
                'discount_amount' => $order->discount_amount,
                'total_amount' => $order->total_amount,
                'currency' => $order->currency,
                'invoice_date' => now()->toDateString(),
                'due_date' => now()->addDays(30)->toDateString(),
                'company_name' => config('app.company_name', 'NGO Shop'),
                'company_address' => config('app.company_address', ''),
                'company_phone' => config('app.company_phone', ''),
                'company_email' => config('app.company_email', ''),
                'customer_name' => $order->shipping_name,
                'customer_email' => $order->shipping_email,
                'customer_address' => $order->shipping_address . ', ' . $order->shipping_city . ', ' . $order->shipping_state . ' ' . $order->shipping_postal_code,
                'customer_phone' => $order->shipping_phone,
                'status' => 'draft'
            ]);

            return response()->json([
                'success' => true,
                'message' => 'Invoice generated successfully',
                'data' => $invoice->load(['order.items.product'])
            ], 201);
        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'Failed to generate invoice',
                'error' => $e->getMessage()
            ], 500);
        }
    }

    public function download($id)
{
    $invoice = \App\Models\Invoice::findOrFail($id);
    $path = $invoice->pdf_path; // e.g., 'invoices/invoice_INV-2025-000004_1721827200.pdf'
    if (!$path || !\Storage::disk('public')->exists($path)) {
        abort(404, 'Invoice PDF not found.');
    }
    return response()->download(storage_path('app/public/' . $path));
}

    public function sendByEmail(Request $request, Invoice $invoice): JsonResponse
    {
        try {
            $validated = $request->validate([
                'email' => 'nullable|email',
                'message' => 'nullable|string'
            ]);

            // Ensure the invoice belongs to the authenticated user
            if ($invoice->user_id !== auth()->id()) {
                return response()->json([
                    'success' => false,
                    'message' => 'Unauthorized access to invoice'
                ], 403);
            }

            $email = $validated['email'] ?? $invoice->customer_email;
            $pdfPath = $this->generateInvoicePDF($invoice);

            // Send email with invoice attachment
            // Mail::to($email)->send(new InvoiceMail($invoice, $pdfPath, $validated['message'] ?? null));

            $invoice->update([
                'sent_at' => now(),
                'status' => 'sent'
            ]);

            return response()->json([
                'success' => true,
                'message' => 'Invoice sent successfully to ' . $email
            ]);
        } catch (ValidationException $e) {
            return response()->json([
                'success' => false,
                'message' => 'Validation failed',
                'errors' => $e->errors()
            ], 422);
        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'Failed to send invoice',
                'error' => $e->getMessage()
            ], 500);
        }
    }

    public function update(Request $request, Invoice $invoice): JsonResponse
    {
        try {
            $validated = $request->validate([
                'due_date' => 'nullable|date|after:today',
                'notes' => 'nullable|string',
                'company_name' => 'nullable|string|max:255',
                'company_address' => 'nullable|string',
                'company_phone' => 'nullable|string|max:20',
                'company_email' => 'nullable|email'
            ]);

            $invoice->update($validated);

            return response()->json([
                'success' => true,
                'message' => 'Invoice updated successfully',
                'data' => $invoice
            ]);
        } catch (ValidationException $e) {
            return response()->json([
                'success' => false,
                'message' => 'Validation failed',
                'errors' => $e->errors()
            ], 422);
        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'Failed to update invoice',
                'error' => $e->getMessage()
            ], 500);
        }
    }

    public function voidInvoice(Invoice $invoice): JsonResponse
    {
        try {
            if (!$invoice->canBeVoided()) {
                return response()->json([
                    'success' => false,
                    'message' => 'Invoice cannot be voided'
                ], 400);
            }

            $invoice->update([
                'status' => 'voided',
                'voided_at' => now()
            ]);

            return response()->json([
                'success' => true,
                'message' => 'Invoice voided successfully',
                'data' => $invoice
            ]);
        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'Failed to void invoice',
                'error' => $e->getMessage()
            ], 500);
        }
    }

    public function monthlyReport(Request $request): JsonResponse
    {
        try {
            $year = $request->get('year', now()->year);
            $month = $request->get('month', now()->month);

            $report = Invoice::whereYear('invoice_date', $year)
                ->whereMonth('invoice_date', $month)
                ->selectRaw('
                    status,
                    COUNT(*) as total_invoices,
                    SUM(total_amount) as total_amount,
                    AVG(total_amount) as average_amount
                ')
                ->groupBy('status')
                ->get();

            return response()->json([
                'success' => true,
                'data' => [
                    'report' => $report,
                    'period' => ['year' => $year, 'month' => $month]
                ]
            ]);
        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'Failed to generate monthly report',
                'error' => $e->getMessage()
            ], 500);
        }
    }

    public function yearlyReport(Request $request): JsonResponse
    {
        try {
            $year = $request->get('year', now()->year);

            $report = Invoice::whereYear('invoice_date', $year)
                ->selectRaw('
                    MONTH(invoice_date) as month,
                    status,
                    COUNT(*) as total_invoices,
                    SUM(total_amount) as total_amount
                ')
                ->groupBy(['month', 'status'])
                ->orderBy('month')
                ->get();

            return response()->json([
                'success' => true,
                'data' => [
                    'report' => $report,
                    'period' => ['year' => $year]
                ]
            ]);
        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'Failed to generate yearly report',
                'error' => $e->getMessage()
            ], 500);
        }
    }

    public function generateInvoicePDF(Invoice $invoice): string
    {
        $invoice->load(['order.items.product']);

        // Generate PDF using DomPDF
        $pdf = Pdf::loadView('invoices.pdf', compact('invoice'));
        
        $fileName = 'invoices/invoice_' . $invoice->invoice_number . '_' . now()->timestamp . '.pdf';
        $pdfContent = $pdf->output();
        
        Storage::disk('public')->put($fileName, $pdfContent);
        
        $invoice->update(['pdf_path' => $fileName]);
        
        return $fileName;
    }


}