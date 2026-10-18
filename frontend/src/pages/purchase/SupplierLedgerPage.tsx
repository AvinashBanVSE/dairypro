import React, { useState } from 'react';
import { useParams, useNavigate } from 'react-router-dom';
import { useQuery } from '@tanstack/react-query';
import { ArrowLeft, Printer } from 'lucide-react';
import apiService from '@/services/api'
import { formatIndianDate } from '@/lib/dateUtils'

;

interface LedgerEntry {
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
}

interface LedgerData {
  supplier: {
    id: string;
    name: string;
    supplier_code: string;
    current_balance: number;
  };
  opening_balance: number;
  entries: LedgerEntry[];
  closing_balance: number;
  total_debits: number;
  total_credits: number;
}

const SupplierLedgerPage: React.FC = () => {
  const { id } = useParams<{ id: string }>();
  const navigate = useNavigate();
  const [fromDate, setFromDate] = useState('');
  const [toDate, setToDate] = useState('');

  const { data: ledger, isLoading } = useQuery<LedgerData>({
    queryKey: ['supplier-ledger', id, fromDate, toDate],
    queryFn: async () => {
      const params = new URLSearchParams();
      if (fromDate) params.append('from_date', fromDate);
      if (toDate) params.append('to_date', toDate);
      
      const response = await apiService.get(`/suppliers/${id}/ledger?${params}`);
      return response.data as LedgerData;
    },
  });

  const handlePrint = () => {
    window.print();
  };

  if (isLoading) {
    return (
      <div className="flex items-center justify-center h-64">
        <div className="animate-spin rounded-full h-8 w-8 border-b-2 border-blue-600"></div>
      </div>
    );
  }

  if (!ledger) {
    return (
      <div className="text-center py-12">
        <p className="text-gray-500">Ledger not found</p>
        <button
          onClick={() => navigate('/purchase/suppliers')}
          className="mt-4 text-blue-600 hover:text-blue-800"
        >
          Back to Suppliers
        </button>
      </div>
    );
  }

  return (
    <div className="space-y-6 print:space-y-4">
      <div className="flex items-center justify-between print:hidden">
        <div className="flex items-center space-x-4">
          <button
            onClick={() => navigate(`/purchase/suppliers/${id}`)}
            className="p-2 hover:bg-gray-100 rounded-md"
          >
            <ArrowLeft className="h-5 w-5" />
          </button>
          <div>
            <h1 className="text-3xl font-bold text-gray-900">Supplier Ledger</h1>
            <p className="text-gray-600">
              {ledger.supplier.name} ({ledger.supplier.supplier_code})
            </p>
          </div>
        </div>
        <div className="flex items-center space-x-2">
          <button
            onClick={handlePrint}
            className="inline-flex items-center px-4 py-2 border border-gray-300 rounded-md shadow-sm text-sm font-medium text-gray-700 bg-white hover:bg-gray-50"
          >
            <Printer className="h-4 w-4 mr-2" />
            Print
          </button>
        </div>
      </div>

      {/* Date Filters */}
      <div className="bg-white rounded-lg shadow p-6 print:hidden">
        <div className="grid grid-cols-1 md:grid-cols-3 gap-4">
          <div>
            <label className="block text-sm font-medium text-gray-700 mb-1">
              From Date
            </label>
            <input
              type="date"
              value={fromDate}
              onChange={(e) => setFromDate(e.target.value)}
              className="w-full px-3 py-2 border border-gray-300 rounded-md focus:ring-2 focus:ring-blue-500 focus:border-transparent"
            />
          </div>
          <div>
            <label className="block text-sm font-medium text-gray-700 mb-1">
              To Date
            </label>
            <input
              type="date"
              value={toDate}
              onChange={(e) => setToDate(e.target.value)}
              className="w-full px-3 py-2 border border-gray-300 rounded-md focus:ring-2 focus:ring-blue-500 focus:border-transparent"
            />
          </div>
          <div className="flex items-end">
            <button
              onClick={() => {
                setFromDate('');
                setToDate('');
              }}
              className="w-full px-4 py-2 border border-gray-300 rounded-md hover:bg-gray-50"
            >
              Clear Filters
            </button>
          </div>
        </div>
      </div>

      {/* Print Header */}
      <div className="hidden print:block bg-white p-6 border-b-2 border-gray-300">
        <h1 className="text-2xl font-bold text-center mb-2">Supplier Ledger Statement</h1>
        <div className="text-center text-sm text-gray-600">
          <p className="font-medium">{ledger.supplier.name}</p>
          <p>Supplier Code: {ledger.supplier.supplier_code}</p>
          {(fromDate || toDate) && (
            <p className="mt-2">
              Period: {fromDate ? formatIndianDate(fromDate) : 'Start'} to {toDate ? formatIndianDate(toDate) : 'End'}
            </p>
          )}
        </div>
      </div>

      {/* Summary Cards */}
      <div className="grid grid-cols-1 md:grid-cols-4 gap-4 print:gap-2">
        <div className="bg-white rounded-lg shadow p-4 print:p-3">
          <p className="text-sm text-gray-500 print:text-xs">Opening Balance</p>
          <p className={`text-xl font-bold mt-1 print:text-base ${
            ledger.opening_balance > 0 ? 'text-red-600' : 
            ledger.opening_balance < 0 ? 'text-green-600' : 
            'text-gray-900'
          }`}>
            ₹{Math.abs(ledger.opening_balance).toFixed(2)}
            {ledger.opening_balance > 0 && <span className="text-xs text-red-500 ml-1">(Dr)</span>}
            {ledger.opening_balance < 0 && <span className="text-xs text-green-500 ml-1">(Cr)</span>}
          </p>
        </div>
        <div className="bg-white rounded-lg shadow p-4 print:p-3">
          <p className="text-sm text-gray-500 print:text-xs">Total Debits</p>
          <p className="text-xl font-bold text-red-600 mt-1 print:text-base">
            ₹{ledger.total_debits.toFixed(2)}
          </p>
        </div>
        <div className="bg-white rounded-lg shadow p-4 print:p-3">
          <p className="text-sm text-gray-500 print:text-xs">Total Credits</p>
          <p className="text-xl font-bold text-green-600 mt-1 print:text-base">
            ₹{ledger.total_credits.toFixed(2)}
          </p>
        </div>
        <div className="bg-white rounded-lg shadow p-4 print:p-3">
          <p className="text-sm text-gray-500 print:text-xs">Closing Balance</p>
          <p className={`text-xl font-bold mt-1 print:text-base ${
            ledger.closing_balance > 0 ? 'text-red-600' : 
            ledger.closing_balance < 0 ? 'text-green-600' : 
            'text-gray-900'
          }`}>
            ₹{Math.abs(ledger.closing_balance).toFixed(2)}
            {ledger.closing_balance > 0 && <span className="text-xs text-red-500 ml-1">(Dr)</span>}
            {ledger.closing_balance < 0 && <span className="text-xs text-green-500 ml-1">(Cr)</span>}
          </p>
        </div>
      </div>

      {/* Ledger Entries */}
      <div className="bg-white rounded-lg shadow print:shadow-none">
        <div className="px-6 py-4 border-b border-gray-200 print:px-3 print:py-2">
          <h3 className="text-lg font-medium text-gray-900 print:text-base">Ledger Entries</h3>
        </div>
        <div className="overflow-x-auto">
          <table className="min-w-full divide-y divide-gray-200 print:text-xs">
            <thead className="bg-gray-50 print:bg-gray-100">
              <tr>
                <th className="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider print:px-2 print:py-1">
                  Date
                </th>
                <th className="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider print:px-2 print:py-1">
                  Transaction
                </th>
                <th className="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider print:px-2 print:py-1">
                  Reference
                </th>
                <th className="px-6 py-3 text-right text-xs font-medium text-gray-500 uppercase tracking-wider print:px-2 print:py-1">
                  Debit (₹)
                </th>
                <th className="px-6 py-3 text-right text-xs font-medium text-gray-500 uppercase tracking-wider print:px-2 print:py-1">
                  Credit (₹)
                </th>
                <th className="px-6 py-3 text-right text-xs font-medium text-gray-500 uppercase tracking-wider print:px-2 print:py-1">
                  Balance (₹)
                </th>
              </tr>
            </thead>
            <tbody className="bg-white divide-y divide-gray-200">
              {ledger.entries.length === 0 ? (
                <tr>
                  <td colSpan={6} className="px-6 py-4 text-center text-gray-500">
                    No transactions found
                  </td>
                </tr>
              ) : (
                ledger.entries.map((entry) => (
                  <tr key={entry.id} className="hover:bg-gray-50 print:hover:bg-white">
                    <td className="px-6 py-4 whitespace-nowrap text-sm text-gray-900 print:px-2 print:py-1">
                      {formatIndianDate(entry.date)}
                    </td>
                    <td className="px-6 py-4 text-sm text-gray-900 print:px-2 print:py-1">
                      <div>
                        <div className="font-medium">{entry.transaction_type}</div>
                        <div className="text-xs text-gray-500">{entry.description}</div>
                      </div>
                    </td>
                    <td className="px-6 py-4 whitespace-nowrap text-sm text-gray-900 print:px-2 print:py-1">
                      <div>
                        <div className="text-xs text-gray-500">{entry.reference_type}</div>
                        <div>{entry.reference_number}</div>
                      </div>
                    </td>
                    <td className="px-6 py-4 whitespace-nowrap text-sm text-right print:px-2 print:py-1">
                      {entry.debit_amount > 0 ? (
                        <span className="text-red-600 font-medium">
                          {entry.debit_amount.toFixed(2)}
                        </span>
                      ) : (
                        <span className="text-gray-400">-</span>
                      )}
                    </td>
                    <td className="px-6 py-4 whitespace-nowrap text-sm text-right print:px-2 print:py-1">
                      {entry.credit_amount > 0 ? (
                        <span className="text-green-600 font-medium">
                          {entry.credit_amount.toFixed(2)}
                        </span>
                      ) : (
                        <span className="text-gray-400">-</span>
                      )}
                    </td>
                    <td className={`px-6 py-4 whitespace-nowrap text-sm text-right font-medium print:px-2 print:py-1 ${
                      entry.balance > 0 ? 'text-red-600' : 
                      entry.balance < 0 ? 'text-green-600' : 
                      'text-gray-900'
                    }`}>
                      {Math.abs(entry.balance).toFixed(2)}
                      {entry.balance > 0 && <span className="text-xs ml-1">(Dr)</span>}
                      {entry.balance < 0 && <span className="text-xs ml-1">(Cr)</span>}
                    </td>
                  </tr>
                ))
              )}
            </tbody>
            <tfoot className="bg-gray-50 print:bg-gray-100">
              <tr>
                <td colSpan={3} className="px-6 py-3 text-right text-sm font-medium text-gray-900 print:px-2 print:py-1">
                  Totals:
                </td>
                <td className="px-6 py-3 text-right text-sm font-bold text-red-600 print:px-2 print:py-1">
                  {ledger.total_debits.toFixed(2)}
                </td>
                <td className="px-6 py-3 text-right text-sm font-bold text-green-600 print:px-2 print:py-1">
                  {ledger.total_credits.toFixed(2)}
                </td>
                <td className={`px-6 py-3 text-right text-sm font-bold print:px-2 print:py-1 ${
                  ledger.closing_balance > 0 ? 'text-red-600' : 
                  ledger.closing_balance < 0 ? 'text-green-600' : 
                  'text-gray-900'
                }`}>
                  {Math.abs(ledger.closing_balance).toFixed(2)}
                  {ledger.closing_balance > 0 && <span className="text-xs ml-1">(Dr)</span>}
                  {ledger.closing_balance < 0 && <span className="text-xs ml-1">(Cr)</span>}
                </td>
              </tr>
            </tfoot>
          </table>
        </div>
      </div>
    </div>
  );
};

export default SupplierLedgerPage;
