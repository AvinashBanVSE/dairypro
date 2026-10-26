import { Routes, Route, Navigate } from 'react-router-dom'
import { useAuthStore } from '@/store/authStore'
import Layout from '@/components/Layout'
import ErrorBoundary from '@/components/ErrorBoundary'
import ProtectedRoute from '@/components/ProtectedRoute'
import LoginPage from '@/pages/auth/LoginPage'
import DashboardPage from '@/pages/DashboardPage'
import DeliveriesPage from '@/pages/deliveries/DeliveriesPage'
import DeliveryDetailsPage from '@/pages/deliveries/DeliveryDetailsPage'
import DeliveryCreatePage from '@/pages/deliveries/DeliveryCreatePage'
import CustomersPage from '@/pages/customers/CustomersPage'
import CustomerDetailsPage from '@/pages/customers/CustomerDetailsPage'
import CustomerLedgerPage from '@/pages/customers/CustomerLedgerPage.tsx'
import SubscriptionsPage from '@/pages/subscriptions/SubscriptionsPage'
import SubscriptionAnalyticsPage from '@/pages/subscriptions/SubscriptionAnalyticsPage'
import AnalyticsPage from '@/pages/analytics/AnalyticsPage'
import BillingPage from '@/pages/billing/BillingPage'
import POSPage from '@/pages/pos/POSPage'
import InventoryPage from '@/pages/inventory/InventoryPage'
import ReportsPage from '@/pages/reports/ReportsPage'
import ProductsPage from '@/pages/products/ProductsPage'
import TaxonomyPage from '@/pages/taxonomy/TaxonomyPage'
import ProfilePage from '@/pages/ProfilePage'
import BranchesPage from '@/pages/branches/BranchesPage'
import UsersPage from '@/pages/users/UsersPage'
import PurchaseDashboard from '@/pages/purchase/PurchaseDashboard'
import SuppliersPage from '@/pages/purchase/SuppliersPage'
import SupplierFormPage from '@/pages/purchase/SupplierFormPage'
import SupplierDetailsPage from '@/pages/purchase/SupplierDetailsPage'
import SupplierLedgerPage from '@/pages/purchase/SupplierLedgerPage'
import PurchaseOrdersPage from '@/pages/purchase/PurchaseOrdersPage'
import PurchaseOrderFormPage from '@/pages/purchase/PurchaseOrderFormPage'
import PurchaseOrderDetailsPage from '@/pages/purchase/PurchaseOrderDetailsPage'
import GoodsReceiptsPage from '@/pages/purchase/GoodsReceiptsPage'
import GoodsReceiptFormPage from '@/pages/purchase/GoodsReceiptFormPage'
import GoodsReceiptDetailsPage from '@/pages/purchase/GoodsReceiptDetailsPage'
import RawMaterialProcessingPage from '@/pages/purchase/RawMaterialProcessingPage'
import RawMaterialProcessingFormPage from '@/pages/purchase/RawMaterialProcessingFormPage'
import SupplierMonthlyStatementsPage from '@/pages/purchase/SupplierMonthlyStatementsPage'
import SupplierMonthlyStatementDetailsPage from '@/pages/purchase/SupplierMonthlyStatementDetailsPage'
import PortalDashboard from '@/pages/portal/PortalDashboard'
import BusinessCreatePage from '@/pages/portal/BusinessCreatePage'
import BusinessDetailsPage from '@/pages/portal/BusinessDetailsPage'
import BusinessEditPage from '@/pages/portal/BusinessEditPage'
import BusinessOwnerCreatePage from '@/pages/portal/BusinessOwnerCreatePage'
import BusinessProfilePage from '@/pages/business/BusinessProfilePage'
import OlaMapsSettingsPage from '@/pages/portal/OlaMapsSettingsPage'

function App() {
  const { isAuthenticated } = useAuthStore()

  if (!isAuthenticated) {
    return (
      <Routes>
        <Route path="/login" element={<LoginPage />} />
        <Route path="*" element={<Navigate to="/login" replace />} />
      </Routes>
    )
  }

  return (
    <ErrorBoundary>
      <Layout>
        <Routes>
        <Route path="/" element={<Navigate to="/dashboard" replace />} />
        <Route path="/dashboard" element={<DashboardPage />} />
        
        {/* Delivery Management */}
        <Route path="/deliveries" element={
          <ProtectedRoute resource="delivery">
            <DeliveriesPage />
          </ProtectedRoute>
        } />
        <Route path="/deliveries/new" element={
          <ProtectedRoute resource="delivery" action="create">
            <DeliveryCreatePage />
          </ProtectedRoute>
        } />
        <Route path="/deliveries/:id" element={
          <ProtectedRoute resource="delivery" action="view">
            <DeliveryDetailsPage />
          </ProtectedRoute>
        } />
        
        {/* Customer Management */}
        <Route path="/customers" element={
          <ProtectedRoute resource="customer">
            <CustomersPage />
          </ProtectedRoute>
        } />
        <Route path="/customers/:id" element={
          <ProtectedRoute resource="customer" action="view">
            <CustomerDetailsPage />
          </ProtectedRoute>
        } />
        <Route path="/customers/:id/ledger" element={
          <ProtectedRoute resource="customer" action="viewLedger">
            <CustomerLedgerPage />
          </ProtectedRoute>
        } />
        
        {/* Subscriptions */}
        <Route path="/subscriptions" element={
          <ProtectedRoute resource="subscription">
            <SubscriptionsPage />
          </ProtectedRoute>
        } />
        <Route path="/subscriptions/analytics" element={
          <ProtectedRoute resource="subscription">
            <SubscriptionAnalyticsPage />
          </ProtectedRoute>
        } />
        
        {/* Analytics & Reports */}
        <Route path="/analytics/*" element={
          <ProtectedRoute resource="report">
            <AnalyticsPage />
          </ProtectedRoute>
        } />
        <Route path="/billing/*" element={
          <ProtectedRoute resource="invoice">
            <BillingPage />
          </ProtectedRoute>
        } />
        <Route path="/reports/*" element={
          <ProtectedRoute resource="report">
            <ReportsPage />
          </ProtectedRoute>
        } />
        
        {/* POS/Counter Sales */}
        <Route path="/pos/*" element={
          <ProtectedRoute resource="counter_sale">
            <POSPage />
          </ProtectedRoute>
        } />
        
        {/* Products & Inventory */}
        <Route path="/products/*" element={
          <ProtectedRoute resource="product">
            <ProductsPage />
          </ProtectedRoute>
        } />
        <Route path="/taxonomy/*" element={
          <ProtectedRoute resource="taxonomy">
            <TaxonomyPage />
          </ProtectedRoute>
        } />
        <Route path="/inventory/*" element={
          <ProtectedRoute resource="inventory">
            <InventoryPage />
          </ProtectedRoute>
        } />
        
        {/* User Management */}
        <Route path="/users" element={
          <ProtectedRoute resource="user">
            <UsersPage />
          </ProtectedRoute>
        } />
        
        {/* Branch Management */}
        <Route path="/branches" element={
          <ProtectedRoute resource="branch">
            <BranchesPage />
          </ProtectedRoute>
        } />
        
        {/* Purchase Management */}
        <Route path="/purchase" element={
          <ProtectedRoute resource="supplier">
            <PurchaseDashboard />
          </ProtectedRoute>
        } />
        <Route path="/purchase/suppliers" element={
          <ProtectedRoute resource="supplier">
            <SuppliersPage />
          </ProtectedRoute>
        } />
        <Route path="/purchase/suppliers/new" element={
          <ProtectedRoute resource="supplier" action="create">
            <SupplierFormPage />
          </ProtectedRoute>
        } />
        <Route path="/purchase/suppliers/:id" element={
          <ProtectedRoute resource="supplier" action="view">
            <SupplierDetailsPage />
          </ProtectedRoute>
        } />
        <Route path="/purchase/suppliers/:id/edit" element={
          <ProtectedRoute resource="supplier" action="update">
            <SupplierFormPage />
          </ProtectedRoute>
        } />
        <Route path="/purchase/suppliers/:id/ledger" element={
          <ProtectedRoute resource="supplier" action="viewLedger">
            <SupplierLedgerPage />
          </ProtectedRoute>
        } />
        <Route path="/purchase/orders" element={
          <ProtectedRoute resource="purchase_order">
            <PurchaseOrdersPage />
          </ProtectedRoute>
        } />
        <Route path="/purchase/orders/new" element={
          <ProtectedRoute resource="purchase_order" action="create">
            <PurchaseOrderFormPage />
          </ProtectedRoute>
        } />
        <Route path="/purchase/orders/:id" element={
          <ProtectedRoute resource="purchase_order" action="view">
            <PurchaseOrderDetailsPage />
          </ProtectedRoute>
        } />
        <Route path="/purchase/orders/:id/edit" element={
          <ProtectedRoute resource="purchase_order" action="update">
            <PurchaseOrderFormPage />
          </ProtectedRoute>
        } />
        <Route path="/purchase/receipts" element={
          <ProtectedRoute resource="goods_receipt">
            <GoodsReceiptsPage />
          </ProtectedRoute>
        } />
        <Route path="/purchase/receipts/new" element={
          <ProtectedRoute resource="goods_receipt" action="create">
            <GoodsReceiptFormPage />
          </ProtectedRoute>
        } />
        <Route path="/purchase/receipts/:id" element={
          <ProtectedRoute resource="goods_receipt" action="view">
            <GoodsReceiptDetailsPage />
          </ProtectedRoute>
        } />
        <Route path="/purchase/receipts/:id/edit" element={
          <ProtectedRoute resource="goods_receipt" action="update">
            <GoodsReceiptFormPage />
          </ProtectedRoute>
        } />
        <Route path="/purchase/processing" element={
          <ProtectedRoute resource="goods_receipt">
            <RawMaterialProcessingPage />
          </ProtectedRoute>
        } />
        <Route path="/purchase/processing/new" element={
          <ProtectedRoute resource="goods_receipt" action="create">
            <RawMaterialProcessingFormPage />
          </ProtectedRoute>
        } />
        <Route path="/purchase/processing/:id" element={
          <ProtectedRoute resource="goods_receipt" action="view">
            <RawMaterialProcessingFormPage />
          </ProtectedRoute>
        } />
        <Route path="/purchase/processing/:id/edit" element={
          <ProtectedRoute resource="goods_receipt" action="update">
            <RawMaterialProcessingFormPage />
          </ProtectedRoute>
        } />
        <Route path="/purchase/suppliers/monthly-statements" element={
          <ProtectedRoute resource="supplier">
            <SupplierMonthlyStatementsPage />
          </ProtectedRoute>
        } />
        <Route path="/purchase/suppliers/monthly-statements/:id" element={
          <ProtectedRoute resource="supplier" action="view">
            <SupplierMonthlyStatementDetailsPage />
          </ProtectedRoute>
        } />
        
        {/* Profile - Always accessible */}
        <Route path="/profile" element={<ProfilePage />} />

        {/* Business Profile */}
        <Route path="/business-profile" element={
          <ProtectedRoute resource="business_profile">
            <BusinessProfilePage />
          </ProtectedRoute>
        } />

        {/* Portal Owner Routes */}
        <Route path="/portal" element={<PortalDashboard />} />
        <Route path="/portal/integrations/ola-maps" element={<OlaMapsSettingsPage />} />
        {/* Redirect old /portal/settings URL to the renamed Ola Maps configuration page */}
        <Route path="/portal/settings" element={<Navigate to="/portal/integrations/ola-maps" replace />} />
        <Route path="/portal/businesses/create" element={<BusinessCreatePage />} />
        <Route path="/portal/businesses/:id" element={<BusinessDetailsPage />} />
        <Route path="/portal/businesses/:id/edit" element={<BusinessEditPage />} />
        <Route path="/portal/businesses/:id/owners/create" element={<BusinessOwnerCreatePage />} />
        
        <Route path="/login" element={<Navigate to="/dashboard" replace />} />
        <Route path="*" element={<Navigate to="/dashboard" replace />} />
        </Routes>
      </Layout>
    </ErrorBoundary>
  )
}

export default App
