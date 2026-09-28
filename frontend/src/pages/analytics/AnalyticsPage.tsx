import { Routes, Route, Navigate } from 'react-router-dom'
import ProductPerformancePage from './ProductPerformancePage'
import CustomerInsightsPage from './CustomerInsightsPage'
import SubscriptionAnalyticsPage from '../subscriptions/SubscriptionAnalyticsPage'

export default function AnalyticsPage() {
  return (
    <Routes>
      <Route path="/" element={<Navigate to="/analytics/subscriptions" replace />} />
      <Route path="/subscriptions" element={<SubscriptionAnalyticsPage />} />
      <Route path="/products" element={<ProductPerformancePage />} />
      <Route path="/customers" element={<CustomerInsightsPage />} />
    </Routes>
  )
}
