import { Routes, Route, Navigate } from 'react-router-dom'
import BillingDashboard from './BillingDashboard'
import InvoicesPage from './InvoicesPage'
import InvoiceDetailsPage from './InvoiceDetailsPage'
import PaymentsPage from './PaymentsPage'
import OutstandingPage from './OutstandingPage'

export default function BillingPage() {
  return (
    <Routes>
      <Route path="/" element={<Navigate to="/billing/dashboard" replace />} />
      <Route path="/dashboard" element={<BillingDashboard />} />
      <Route path="/invoices" element={<InvoicesPage />} />
      <Route path="/invoices/:id" element={<InvoiceDetailsPage />} />
      <Route path="/payments" element={<PaymentsPage />} />
      <Route path="/outstanding" element={<OutstandingPage />} />
    </Routes>
  )
}

