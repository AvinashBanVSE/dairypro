import React, { useState } from 'react';
import { useQuery, useMutation, useQueryClient } from '@tanstack/react-query';
import apiService from '@/services/api';
import { useAuthStore } from '@/store/authStore';
import { 
  Plus, 
  Eye,
  Edit,
  Trash2,
  Beaker
} from 'lucide-react';
import { Link } from 'react-router-dom';
import { formatIndianDate } from '@/lib/dateUtils';


interface ProcessingOutput {
  id: string;
  product_variant_id: string;
  output_quantity: number;
  unit: string;
  conversion_rate: number;
  notes?: string;
  productVariant?: {
    id: string;
    name: string;
    sku: string;
  };
}

interface RawMaterialProcessing {
  id: string;
  goods_receipt_id: string;
  raw_material_type: string;
  raw_quantity: number;
  raw_unit: string;
  processing_date: string;
  wastage_quantity: number;
  wastage_percentage: number;
  wastage_reason?: string;
  processing_notes?: string;
  created_at: string;
  outputs: ProcessingOutput[];
  processedBy?: {
    id: string;
    name: string;
  };
}

const RawMaterialProcessingPage: React.FC = () => {
  const { selectedBusinessId, selectedBranchId, isPortalOwner, isBusinessOwner } = useAuthStore();
  const requiresBusinessContext = isPortalOwner || isBusinessOwner;
  const hasBusinessContext = requiresBusinessContext ? !!selectedBusinessId : true;
  
  const [materialTypeFilter, setMaterialTypeFilter] = useState<string>('all');
  const [fromDate, setFromDate] = useState('');
  const [toDate, setToDate] = useState('');

  const queryClient = useQueryClient();

  // Fetch raw material processing records
  const { data: processings, isLoading } = useQuery({
    queryKey: ['raw-material-processings', { materialType: materialTypeFilter, from: fromDate, to: toDate, selectedBusinessId, selectedBranchId }],
    queryFn: async () => {
      const params: Record<string, string> = {};
      if (materialTypeFilter !== 'all') params.raw_material_type = materialTypeFilter;
      if (fromDate) params.from_date = fromDate;
      if (toDate) params.to_date = toDate;
      
      const response = await apiService.get('/raw-material-processings', params);
      return response;
    },
    enabled: hasBusinessContext,
    retry: false,
  });

  // Delete processing mutation
  const deleteProcessingMutation = useMutation({
    mutationFn: async (id: string) => {
      await apiService.delete(`/raw-material-processings/${id}`);
    },
    onSuccess: () => {
      queryClient.invalidateQueries({ queryKey: ['raw-material-processings'] });
    },
  });

  const handleDelete = (processing: RawMaterialProcessing) => {
    if (window.confirm(`Are you sure you want to delete this ${processing.raw_material_type} processing record?`)) {
      deleteProcessingMutation.mutate(processing.id);
    }
  };

  // Calculate total output from outputs array
  const getTotalOutput = (outputs: ProcessingOutput[]): number => {
    return outputs?.reduce((sum, output) => sum + output.output_quantity, 0) || 0;
  };

  // Calculate efficiency percentage
  const getEfficiency = (processing: RawMaterialProcessing): number => {
    if (processing.raw_quantity === 0) return 0;
    return ((processing.raw_quantity - processing.wastage_quantity) / processing.raw_quantity) * 100;
  };

  // Get wastage badge color based on percentage
  const getWastageBadge = (percentage: number) => {
    if (percentage <= 5) {
      return 'bg-green-100 text-green-800';
    } else if (percentage <= 10) {
      return 'bg-yellow-100 text-yellow-800';
    } else {
      return 'bg-red-100 text-red-800';
    }
  };

  if (isLoading) {
    return (
      <div className="flex items-center justify-center h-64">
        <div className="animate-spin rounded-full h-8 w-8 border-b-2 border-blue-600"></div>
      </div>
    );
  }

  return (
    <div className="space-y-6">
      <div className="flex items-center justify-between">
        <div>
          <h1 className="text-3xl font-bold text-gray-900">Raw Material Processing</h1>
          <p className="text-gray-600">Track raw material processing and conversion efficiency</p>
        </div>
        <Link
          to="/purchase/processing/new"
          className="inline-flex items-center px-4 py-2 border border-transparent rounded-md shadow-sm text-sm font-medium text-white bg-blue-600 hover:bg-blue-700 focus:outline-none focus:ring-2 focus:ring-offset-2 focus:ring-blue-500"
        >
          <Plus className="h-4 w-4 mr-2" />
          New Processing
        </Link>
      </div>

      {/* Filters */}
      <div className="bg-white rounded-lg shadow p-6">
        <div className="grid grid-cols-1 md:grid-cols-3 gap-4">
          <select
            value={materialTypeFilter}
            onChange={(e) => setMaterialTypeFilter(e.target.value)}
            className="w-full px-3 py-2 border border-gray-300 rounded-md focus:ring-2 focus:ring-blue-500 focus:border-transparent"
          >
            <option value="all">All Materials</option>
            <option value="milk">Milk</option>
            <option value="cream">Cream</option>
            <option value="curd">Curd</option>
            <option value="other">Other</option>
          </select>
          <input
            type="date"
            placeholder="From Date"
            value={fromDate}
            onChange={(e) => setFromDate(e.target.value)}
            className="w-full px-3 py-2 border border-gray-300 rounded-md focus:ring-2 focus:ring-blue-500 focus:border-transparent"
          />
          <input
            type="date"
            placeholder="To Date"
            value={toDate}
            onChange={(e) => setToDate(e.target.value)}
            className="w-full px-3 py-2 border border-gray-300 rounded-md focus:ring-2 focus:ring-blue-500 focus:border-transparent"
          />
        </div>
      </div>

      {/* Processings Table */}
      <div className="bg-white rounded-lg shadow">
        <div className="px-6 py-4 border-b border-gray-200">
          <h3 className="text-lg font-medium text-gray-900">
            Raw Material Processings ({(processings as any)?.data?.total || (processings as any)?.data?.data?.length || 0})
          </h3>
        </div>
        <div className="overflow-x-auto">
          <table className="min-w-full divide-y divide-gray-200">
            <thead className="bg-gray-50">
              <tr>
                <th className="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">ID</th>
                <th className="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Material</th>
                <th className="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Input</th>
                <th className="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Output</th>
                <th className="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Wastage</th>
                <th className="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Efficiency</th>
                <th className="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Date</th>
                <th className="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Actions</th>
              </tr>
            </thead>
            <tbody className="bg-white divide-y divide-gray-200">
              {((processings as any)?.data?.data || []).map((processing: RawMaterialProcessing) => (
                <tr key={processing.id} className="hover:bg-gray-50">
                  <td className="px-6 py-4 whitespace-nowrap">
                    <div>
                      <div className="font-medium text-gray-900">#{processing.id.slice(-8)}</div>
                      <div className="text-sm text-gray-500">
                        {processing.outputs?.length || 0} output(s)
                      </div>
                    </div>
                  </td>
                  <td className="px-6 py-4 whitespace-nowrap">
                    <div className="font-medium text-gray-900 capitalize">{processing.raw_material_type}</div>
                  </td>
                  <td className="px-6 py-4 whitespace-nowrap">
                    <div className="font-medium text-gray-900">
                      {processing.raw_quantity} {processing.raw_unit}
                    </div>
                  </td>
                  <td className="px-6 py-4 whitespace-nowrap">
                    <div className="font-medium text-gray-900">
                      {getTotalOutput(processing.outputs).toFixed(2)}
                    </div>
                    <div className="text-xs text-gray-500">
                      {processing.outputs?.map(o => o.productVariant?.name).filter(Boolean).join(', ').slice(0, 30) || 'N/A'}
                      {(processing.outputs?.map(o => o.productVariant?.name).filter(Boolean).join(', ').length || 0) > 30 ? '...' : ''}
                    </div>
                  </td>
                  <td className="px-6 py-4 whitespace-nowrap">
                    <span className={`inline-flex px-2 py-1 text-xs font-semibold rounded-full ${getWastageBadge(processing.wastage_percentage)}`}>
                      {processing.wastage_quantity} ({processing.wastage_percentage.toFixed(1)}%)
                    </span>
                  </td>
                  <td className="px-6 py-4 whitespace-nowrap">
                    <div className="font-medium text-gray-900">{getEfficiency(processing).toFixed(1)}%</div>
                  </td>
                  <td className="px-6 py-4 whitespace-nowrap">
                    <div className="text-sm text-gray-900">
                      {formatIndianDate(processing.processing_date)}
                    </div>
                    <div className="text-xs text-gray-500">
                      by {processing.processedBy?.name || 'Unknown'}
                    </div>
                  </td>
                  <td className="px-6 py-4 whitespace-nowrap text-sm font-medium">
                    <div className="flex items-center space-x-2">
                      <Link
                        to={`/purchase/processing/${processing.id}`}
                        className="text-blue-600 hover:text-blue-900"
                        title="View Details"
                      >
                        <Eye className="h-4 w-4" />
                      </Link>
                      <Link
                        to={`/purchase/processing/${processing.id}/edit`}
                        className="text-indigo-600 hover:text-indigo-900"
                        title="Edit"
                      >
                        <Edit className="h-4 w-4" />
                      </Link>
                      <button
                        onClick={() => handleDelete(processing)}
                        disabled={deleteProcessingMutation.isPending}
                        className="text-red-600 hover:text-red-900 disabled:opacity-50"
                        title="Delete"
                      >
                        <Trash2 className="h-4 w-4" />
                      </button>
                    </div>
                  </td>
                </tr>
              ))}
            </tbody>
          </table>
        </div>
        
        {/* Empty State */}
        {((processings as any)?.data?.data || []).length === 0 && (
          <div className="text-center py-12">
            <Beaker className="mx-auto h-12 w-12 text-gray-400" />
            <h3 className="mt-2 text-sm font-medium text-gray-900">No processing records</h3>
            <p className="mt-1 text-sm text-gray-500">Get started by creating a new processing record.</p>
            <div className="mt-6">
              <Link
                to="/purchase/processing/new"
                className="inline-flex items-center px-4 py-2 border border-transparent shadow-sm text-sm font-medium rounded-md text-white bg-blue-600 hover:bg-blue-700"
              >
                <Plus className="h-4 w-4 mr-2" />
                New Processing
              </Link>
            </div>
          </div>
        )}
      </div>
    </div>
  );
};

export default RawMaterialProcessingPage;
