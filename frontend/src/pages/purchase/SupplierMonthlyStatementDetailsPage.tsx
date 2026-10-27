import React, { useState } from 'react';
import { useQuery, useMutation, useQueryClient } from '@tanstack/react-query';
import { useParams, Link } from 'react-router-dom';
import { 
  ArrowLeft,
  Download,
  Send,
  CheckCircle,
  IndianRupee,
  FileText,
  Phone,
  Mail,
  MapPin,
  Clock,
  AlertCircle
} from 'lucide-react';
import apiService from '@/services/api';
import toast from 'react-hot-toast';
import { formatIndianDate } from '@/lib/dateUtils';
import { getTodayLocal } from '@/utils/dateUtils';


interface Transaction {
  id: string;
  date: string;
  transaction_type: string;
  reference_type: string;
  reference_id: string;
  reference_number: string;
  debit_amount: number;
  credit_amount: number;
  balance: number;
  description: string;
  payment_method?: string;
  payment_date?: string;
}



const SupplierMonthlyStatementDetailsPage: React.FC = () => {
  const { id } = useParams<{ id: string }>();
  const [showPaymentModal, setShowPaymentModal] = useState(false);
  const [paymentData, setPaymentData] = useState({
    amount: '',
    payment_method: 'cash',
    payment_date: getTodayLocal(),
    reference_number: '',
    notes: ''
  });

  const queryClient = useQueryClient();

  // Fetch statement details
  const { data: statementDetails, isLoading } = useQuery({
    queryKey: ['supplier-monthly-statement-details', id],
    queryFn: async () => {
      const response = await apiService.get(`/supplier-monthly/statements/${id}/details`);
      return response;
    },
  });

  // Update status mutation
  const updateStatusMutation = useMutation({
    mutationFn: async (status: string) => {
      const response = await apiService.put(`/supplier-monthly/statements/${id}/status`, { status });
      return response;
    },
    onSuccess: (data: any) => {
      toast.success(data.message || 'Status updated successfully');
      queryClient.invalidateQueries({ queryKey: ['supplier-monthly-statement-details', id] });
    },
    onError: (error: any) => {
      const errorMessage = error.response?.data?.message || 'Failed to update status';
      toast.error(errorMessage);
    },
  });

  // Record payment mutation
  const recordPaymentMutation = useMutation({
    mutationFn: async (data: any) => {
      const response = await apiService.post('/supplier-monthly/payments', {
        statement_id: id,
        ...data
      });
      return response;
    },
    onSuccess: (data: any) => {
      toast.success(data.message || 'Payment recorded successfully');
      queryClient.invalidateQueries({ queryKey: ['supplier-monthly-statement-details', id] });
      setShowPaymentModal(false);
      setPaymentData({
        amount: '',
        payment_method: 'cash',
        payment_date: getTodayLocal(),
        reference_number: '',
        notes: ''
      });
    },
    onError: (error: any) => {
      const errorMessage = error.response?.data?.message || 'Failed to record payment';
      toast.error(errorMessage);
    },
  });

  const handleRecordPayment = () => {
    if (!paymentData.amount || parseFloat(paymentData.amount) <= 0) {
      toast.error('Please enter a valid amount');
      return;
    }

    recordPaymentMutation.mutate(paymentData);
  };

  const getTransactionIcon = (type: string) => {
    switch (type) {
      case 'purchase':
        return <FileText className="h-4 w-4 text-red-500" />;
      case 'payment':
        return <CheckCircle className="h-4 w-4 text-green-500" />;
      case 'credit_note':
        return <CheckCircle className="h-4 w-4 text-blue-500" />;
      case 'debit_note':
        return <AlertCircle className="h-4 w-4 text-orange-500" />;
      case 'advance':
        return <Clock className="h-4 w-4 text-purple-500" />;
      default:
        return <FileText className="h-4 w-4 text-gray-500" />;
    }
  };

  const getTransactionColor = (type: string) => {
    switch (type) {
      case 'purchase':
        return 'text-red-600';
      case 'payment':
        return 'text-green-600';
      case 'credit_note':
        return 'text-blue-600';
      case 'debit_note':
        return 'text-orange-600';
      case 'advance':
        return 'text-purple-600';
      default:
        return 'text-gray-600';
    }
  };

  if (isLoading) {
    return (
      <div className="flex items-center justify-center h-64">
        <div className="animate-spin rounded-full h-8 w-8 border-b-2 border-blue-600"></div>
      </div>
    );
  }

  const statement = (statementDetails as any)?.data?.statement;
  const transactions = (statementDetails as any)?.data?.transactions || [];

  if (!statement) {
    return (
      <div className="text-center py-12">
        <AlertCircle className="h-12 w-12 text-gray-400 mx-auto mb-4" />
        <h3 className="text-lg font-medium text-gray-900 mb-2">Statement not found</h3>
        <p className="text-gray-500">The requested statement could not be found.</p>
      </div>
    );
  }

  return (
    <div className="space-y-6">
      {/* Header */}
      <div className="flex items-center justify-between">
        <div className="flex items-center space-x-4">
          <Link
            to="/purchase/suppliers/monthly-statements"
            className="p-2 hover:bg-gray-100 rounded-lg"
          >
            <ArrowLeft className="h-5 w-5" />
          </Link>
          <div>
            <h1 className="text-3xl font-bold text-gray-900">{statement.statement_number}</h1>
            <p className="text-gray-600">{statement.supplier.name} - {statement.statement_month}</p>
          </div>
        </div>
        <div className="flex items-center space-x-3">
          <button className="inline-flex items-center px-4 py-2 border border-gray-300 rounded-md shadow-sm text-sm font-medium text-gray-700 bg-white hover:bg-gray-50">
            <Download className="h-4 w-4 mr-2" />
            Download PDF
          </button>
          {statement.status === 'generated' && (
            <button
              onClick={() => updateStatusMutation.mutate('sent')}
              className="inline-flex items-center px-4 py-2 border border-transparent rounded-md shadow-sm text-sm font-medium text-white bg-blue-600 hover:bg-blue-700"
            >
              <Send className="h-4 w-4 mr-2" />
              Send to Supplier
            </button>
          )}
          {statement.status === 'sent' && (
            <button
              onClick={() => updateStatusMutation.mutate('acknowledged')}
              className="inline-flex items-center px-4 py-2 border border-transparent rounded-md shadow-sm text-sm font-medium text-white bg-green-600 hover:bg-green-700"
            >
              <CheckCircle className="h-4 w-4 mr-2" />
              Mark Acknowledged
            </button>
          )}
          {!statement.is_fully_paid && (
            <button
              onClick={() => setShowPaymentModal(true)}
              className="inline-flex items-center px-4 py-2 border border-transparent rounded-md shadow-sm text-sm font-medium text-white bg-green-600 hover:bg-green-700"
            >
              <IndianRupee className="h-4 w-4 mr-2" />
              Record Payment
            </button>
          )}
        </div>
      </div>

      {/* Statement Summary */}
      <div className="bg-white rounded-lg shadow">
        <div className="px-6 py-4 border-b border-gray-200">
          <h3 className="text-lg font-medium text-gray-900">Statement Summary</h3>
        </div>
        <div className="p-6">
          <div className="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-4 gap-6">
            <div className="bg-gray-50 rounded-lg p-4">
              <div className="flex items-center">
                <div className="p-2 bg-gray-200 rounded-lg">
                  <FileText className="h-5 w-5 text-gray-600" />
                </div>
                <div className="ml-3">
                  <p className="text-sm font-medium text-gray-500">Opening Balance</p>
                  <p className="text-lg font-semibold text-gray-900">
                    ₹{Math.abs(Number(statement.opening_balance)).toFixed(2)}
                  </p>
                </div>
              </div>
            </div>
            <div className="bg-red-50 rounded-lg p-4">
              <div className="flex items-center">
                <div className="p-2 bg-red-200 rounded-lg">
                  <FileText className="h-5 w-5 text-red-600" />
                </div>
                <div className="ml-3">
                  <p className="text-sm font-medium text-gray-500">Total Purchases</p>
                  <p className="text-lg font-semibold text-red-600">
                    ₹{Number(statement.total_purchases).toFixed(2)}
                  </p>
                </div>
              </div>
            </div>
            <div className="bg-green-50 rounded-lg p-4">
              <div className="flex items-center">
                <div className="p-2 bg-green-200 rounded-lg">
                  <IndianRupee className="h-5 w-5 text-green-600" />
                </div>
                <div className="ml-3">
                  <p className="text-sm font-medium text-gray-500">Total Payments</p>
                  <p className="text-lg font-semibold text-green-600">
                    ₹{Number(statement.total_payments).toFixed(2)}
                  </p>
                </div>
              </div>
            </div>
            <div className="bg-blue-50 rounded-lg p-4">
              <div className="flex items-center">
                <div className="p-2 bg-blue-200 rounded-lg">
                  <CheckCircle className="h-5 w-5 text-blue-600" />
                </div>
                <div className="ml-3">
                  <p className="text-sm font-medium text-gray-500">Closing Balance</p>
                  <p className={`text-lg font-semibold ${statement.closing_balance >= 0 ? 'text-red-600' : 'text-green-600'}`}>
                    ₹{Math.abs(Number(statement.closing_balance)).toFixed(2)}
                  </p>
                </div>
              </div>
            </div>
          </div>
        </div>
      </div>

      {/* Supplier Information */}
      <div className="bg-white rounded-lg shadow">
        <div className="px-6 py-4 border-b border-gray-200">
          <h3 className="text-lg font-medium text-gray-900">Supplier Information</h3>
        </div>
        <div className="p-6">
          <div className="grid grid-cols-1 md:grid-cols-2 gap-6">
            <div>
              <h4 className="font-medium text-gray-900 mb-2">{statement.supplier.name}</h4>
              <p className="text-sm text-gray-500 mb-1">Code: {statement.supplier.supplier_code}</p>
              <p className="text-sm text-gray-500 mb-1">Type: {statement.supplier.supplier_type}</p>
            </div>
            <div className="space-y-2">
              <div className="flex items-center text-sm text-gray-600">
                <Phone className="h-4 w-4 mr-2" />
                {statement.supplier.phone}
              </div>
              {statement.supplier.email && (
                <div className="flex items-center text-sm text-gray-600">
                  <Mail className="h-4 w-4 mr-2" />
                  {statement.supplier.email}
                </div>
              )}
              <div className="flex items-start text-sm text-gray-600">
                <MapPin className="h-4 w-4 mr-2 mt-0.5" />
                {statement.supplier.address}
              </div>
            </div>
          </div>
        </div>
      </div>

      {/* Transactions */}
      <div className="bg-white rounded-lg shadow">
        <div className="px-6 py-4 border-b border-gray-200">
          <h3 className="text-lg font-medium text-gray-900">Transaction Details</h3>
        </div>
        <div className="overflow-x-auto">
          <table className="min-w-full divide-y divide-gray-200">
            <thead className="bg-gray-50">
              <tr>
                <th className="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Date</th>
                <th className="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Type</th>
                <th className="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Reference</th>
                <th className="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Description</th>
                <th className="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Debit</th>
                <th className="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Credit</th>
                <th className="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Balance</th>
              </tr>
            </thead>
            <tbody className="bg-white divide-y divide-gray-200">
              {transactions.map((transaction: Transaction) => (
                <tr key={transaction.id} className="hover:bg-gray-50">
                  <td className="px-6 py-4 whitespace-nowrap text-sm text-gray-900">
                    {formatIndianDate(transaction.date)}
                  </td>
                  <td className="px-6 py-4 whitespace-nowrap">
                    <div className="flex items-center">
                      {getTransactionIcon(transaction.transaction_type)}
                      <span className={`ml-2 text-sm font-medium ${getTransactionColor(transaction.transaction_type)}`}>
                        {transaction.transaction_type.replace('_', ' ').toUpperCase()}
                      </span>
                    </div>
                  </td>
                  <td className="px-6 py-4 whitespace-nowrap text-sm text-gray-900">
                    {transaction.reference_number}
                  </td>
                  <td className="px-6 py-4 text-sm text-gray-900">
                    <div>
                      <div>{transaction.description}</div>
                      {transaction.payment_method && (
                        <div className="text-xs text-gray-500 mt-1">
                          Payment Method: {transaction.payment_method.replace('_', ' ').toUpperCase()}
                        </div>
                      )}
                      {transaction.payment_date && transaction.payment_date !== transaction.date && (
                        <div className="text-xs text-gray-500 mt-1">
                          Payment Date: {formatIndianDate(transaction.payment_date)}
                        </div>
                      )}
                    </div>
                  </td>
                  <td className="px-6 py-4 whitespace-nowrap text-sm text-red-600">
                    {transaction.debit_amount > 0 ? `₹${Number(transaction.debit_amount).toFixed(2)}` : '-'}
                  </td>
                  <td className="px-6 py-4 whitespace-nowrap text-sm text-green-600">
                    {transaction.credit_amount > 0 ? `₹${Number(transaction.credit_amount).toFixed(2)}` : '-'}
                  </td>
                  <td className="px-6 py-4 whitespace-nowrap text-sm font-medium text-gray-900">
                    ₹{Number(transaction.balance).toFixed(2)}
                  </td>
                </tr>
              ))}
            </tbody>
          </table>
        </div>
      </div>

      {/* Payment Modal */}
      {showPaymentModal && (
        <div className="fixed inset-0 bg-black bg-opacity-50 flex items-center justify-center p-4 z-50">
          <div className="bg-white rounded-xl shadow-2xl max-w-md w-full">
            <div className="p-6 border-b border-gray-200">
              <h3 className="text-lg font-semibold text-gray-900">Record Payment</h3>
            </div>
            <div className="p-6 space-y-4">
              <div>
                <label className="block text-sm font-medium text-gray-700 mb-1">
                  Amount <span className="text-red-500">*</span>
                </label>
                <input
                  type="number"
                  step="0.01"
                  min="0.01"
                  value={paymentData.amount}
                  onChange={(e) => setPaymentData(prev => ({ ...prev, amount: e.target.value }))}
                  className="w-full px-3 py-2 border border-gray-300 rounded-md focus:ring-2 focus:ring-blue-500 focus:border-transparent"
                  placeholder="Enter amount"
                />
              </div>
              <div>
                <label className="block text-sm font-medium text-gray-700 mb-1">
                  Payment Method
                </label>
                <select
                  value={paymentData.payment_method}
                  onChange={(e) => setPaymentData(prev => ({ ...prev, payment_method: e.target.value }))}
                  className="w-full px-3 py-2 border border-gray-300 rounded-md focus:ring-2 focus:ring-blue-500 focus:border-transparent"
                >
                  <option value="cash">Cash</option>
                  <option value="upi">UPI</option>
                  <option value="card">Card</option>
                  <option value="cheque">Cheque</option>
                  <option value="bank_transfer">Bank Transfer</option>
                </select>
              </div>
              <div>
                <label className="block text-sm font-medium text-gray-700 mb-1">
                  Payment Date
                </label>
                <input
                  type="date"
                  value={paymentData.payment_date}
                  onChange={(e) => setPaymentData(prev => ({ ...prev, payment_date: e.target.value }))}
                  className="w-full px-3 py-2 border border-gray-300 rounded-md focus:ring-2 focus:ring-blue-500 focus:border-transparent"
                />
              </div>
              <div>
                <label className="block text-sm font-medium text-gray-700 mb-1">
                  Reference Number
                </label>
                <input
                  type="text"
                  value={paymentData.reference_number}
                  onChange={(e) => setPaymentData(prev => ({ ...prev, reference_number: e.target.value }))}
                  className="w-full px-3 py-2 border border-gray-300 rounded-md focus:ring-2 focus:ring-blue-500 focus:border-transparent"
                  placeholder="Optional"
                />
              </div>
              <div>
                <label className="block text-sm font-medium text-gray-700 mb-1">
                  Notes
                </label>
                <textarea
                  value={paymentData.notes}
                  onChange={(e) => setPaymentData(prev => ({ ...prev, notes: e.target.value }))}
                  className="w-full px-3 py-2 border border-gray-300 rounded-md focus:ring-2 focus:ring-blue-500 focus:border-transparent"
                  rows={3}
                  placeholder="Optional notes"
                />
              </div>
            </div>
            <div className="px-6 py-4 bg-gray-50 flex justify-end space-x-3">
              <button
                onClick={() => setShowPaymentModal(false)}
                className="px-4 py-2 border border-gray-300 rounded-md text-gray-700 hover:bg-gray-50"
              >
                Cancel
              </button>
              <button
                onClick={handleRecordPayment}
                disabled={recordPaymentMutation.isPending}
                className="px-4 py-2 bg-green-600 text-white rounded-md hover:bg-green-700 disabled:opacity-50"
              >
                {recordPaymentMutation.isPending ? 'Recording...' : 'Record Payment'}
              </button>
            </div>
          </div>
        </div>
      )}
    </div>
  );
};

export default SupplierMonthlyStatementDetailsPage;
