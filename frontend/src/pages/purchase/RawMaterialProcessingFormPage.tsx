import React, { useState, useEffect } from 'react';
import { useNavigate, useParams } from 'react-router-dom';
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import apiService from '@/services/api';
import { useAuthStore } from '@/store/authStore';
import { ArrowLeft, Loader, Plus, Trash2, AlertCircle } from 'lucide-react';
import { formatIndianDate } from '@/lib/dateUtils';
import { getTodayLocal } from '@/utils/dateUtils';


interface GoodsReceipt {
  id: string;
  receipt_number: string;
  receipt_date: string;
  supplier?: {
    id: string;
    name: string;
  };
  items?: Array<{
    raw_material_type?: string;
    quantity_received: number;
    unit: string;
  }>;
}

interface ProductVariant {
  id: string;
  name: string;
  sku: string;
  unit?: string;
}

interface OutputProduct {
  product_variant_id: string;
  output_quantity: number;
  unit: string;
  conversion_rate: number;
  notes: string;
}

const RawMaterialProcessingFormPage: React.FC = () => {
  const navigate = useNavigate();
  const { id } = useParams<{ id?: string }>();
  const { user, selectedBranchId } = useAuthStore(); // Auth context for API calls
  const queryClient = useQueryClient();
  const isEditMode = !!id;
  // Staff are branch-locked via user.branch_id; owners via selectedBranchId.
  const branchScope = user?.branch_id ?? selectedBranchId ?? 'all';

  const [formData, setFormData] = useState({
    goods_receipt_id: '',
    raw_material_type: 'milk',
    raw_quantity: 0,
    raw_unit: 'liters',
    processing_date: getTodayLocal(),
    wastage_quantity: 0,
    wastage_percentage: 0,
    wastage_reason: '',
    processing_notes: '',
  });

  const [outputs, setOutputs] = useState<OutputProduct[]>([
    { product_variant_id: '', output_quantity: 0, unit: 'liters', conversion_rate: 0, notes: '' }
  ]);

  const [errors, setErrors] = useState<Record<string, string>>({});

  // Fetch goods receipts with raw materials
  const { data: goodsReceiptsData } = useQuery<GoodsReceipt[]>({
    queryKey: ['goods-receipts-for-processing', branchScope],
    queryFn: async () => {
      const response = await apiService.get<any>('/goods-receipts', { per_page: 100 });
      return (response.data as any)?.data || [];
    },
  });

  // Fetch products for output selection (product-variants route does not exist)
  const { data: productVariantsData } = useQuery<ProductVariant[]>({
    queryKey: ['product-variants-for-processing', branchScope],
    queryFn: async () => {
      const response = await apiService.get<any>('/products', { per_page: 200 });
      const products = (response.data as any)?.data || [];
      return products.map((p: any) => ({
        id: p.id,
        name: p.name,
        sku: p.sku || p.code || 'N/A',
      }));
    },
  });

  // Auto-calculate wastage percentage when wastage or raw quantity changes
  useEffect(() => {
    if (formData.raw_quantity > 0) {
      const percentage = (formData.wastage_quantity / formData.raw_quantity) * 100;
      setFormData(prev => ({ ...prev, wastage_percentage: Math.round(percentage * 100) / 100 }));
    }
  }, [formData.wastage_quantity, formData.raw_quantity]);


  // Add new output product
  const addOutput = () => {
    setOutputs([...outputs, { product_variant_id: '', output_quantity: 0, unit: 'liters', conversion_rate: 0, notes: '' }]);
  };

  // Remove output product
  const removeOutput = (index: number) => {
    if (outputs.length > 1) {
      setOutputs(outputs.filter((_, i) => i !== index));
    }
  };

  // Update output field
  const updateOutput = (index: number, field: keyof OutputProduct, value: string | number) => {
    const newOutputs = [...outputs];
    (newOutputs[index] as any)[field] = value;
    
    // Auto-calculate conversion rate when output quantity changes
    if (field === 'output_quantity' && formData.raw_quantity > 0 && typeof value === 'number' && value > 0) {
      newOutputs[index].conversion_rate = Math.round((formData.raw_quantity / value) * 10000) / 10000;
    }
    
    setOutputs(newOutputs);
  };

  // Calculate total output
  const getTotalOutput = () => outputs.reduce((sum, o) => sum + o.output_quantity, 0);

  // Calculate efficiency
  const getEfficiency = () => {
    if (formData.raw_quantity === 0) return 0;
    return ((formData.raw_quantity - formData.wastage_quantity) / formData.raw_quantity) * 100;
  };

  // Create mutation
  const createMutation = useMutation({
    mutationFn: async (data: any) => {
      const response = await apiService.post('/raw-material-processings', data);
      return response.data;
    },
    onSuccess: () => {
      queryClient.invalidateQueries({ queryKey: ['raw-material-processings'] });
      navigate('/purchase/processing');
    },
  });

  // Update mutation
  const updateMutation = useMutation({
    mutationFn: async (data: any) => {
      const response = await apiService.put(`/raw-material-processings/${id}`, data);
      return response.data;
    },
    onSuccess: () => {
      queryClient.invalidateQueries({ queryKey: ['raw-material-processings'] });
      navigate('/purchase/processing');
    },
  });

  const handleSubmit = async (e: React.FormEvent) => {
    e.preventDefault();
    setErrors({});

    // Validation
    if (!formData.goods_receipt_id) {
      setErrors({ goods_receipt_id: 'Goods Receipt is required' });
      return;
    }

    if (formData.raw_quantity <= 0) {
      setErrors({ raw_quantity: 'Raw quantity must be greater than 0' });
      return;
    }

    // Validate outputs
    const invalidOutputs = outputs.filter(o => !o.product_variant_id || o.output_quantity <= 0);
    if (invalidOutputs.length > 0) {
      setErrors({ outputs: 'All output products must have a product selected and quantity > 0' });
      return;
    }

    // Check conservation of mass
    const totalOutput = getTotalOutput();
    const effectiveQuantity = formData.raw_quantity - formData.wastage_quantity;
    if (totalOutput > effectiveQuantity) {
      setErrors({ outputs: `Total output (${totalOutput}) cannot exceed effective quantity (${effectiveQuantity})` });
      return;
    }

    const submitData = {
      ...formData,
      outputs: outputs.map(o => ({
        ...o,
        output_quantity: o.output_quantity,
        conversion_rate: o.conversion_rate > 0 ? o.conversion_rate : (formData.raw_quantity / o.output_quantity)
      })),
    };

    if (isEditMode) {
      updateMutation.mutate(submitData);
    } else {
      createMutation.mutate(submitData);
    }
  };

  const isLoading = createMutation.isPending || updateMutation.isPending;

  return (
    <div className="space-y-6">
      {/* Header */}
      <div className="flex items-center gap-4">
        <button
          onClick={() => navigate('/purchase/processing')}
          className="p-2 hover:bg-gray-100 rounded-lg"
        >
          <ArrowLeft className="h-5 w-5" />
        </button>
        <div>
          <h1 className="text-3xl font-bold text-gray-900">
            {isEditMode ? 'Edit Processing Record' : 'New Raw Material Processing'}
          </h1>
          <p className="text-gray-600">
            {isEditMode ? 'Update processing details' : 'Convert raw materials into finished products'}
          </p>
        </div>
      </div>

      {/* Form */}
      <form onSubmit={handleSubmit} className="space-y-6">
        {/* Source & Basic Info */}
        <div className="bg-white rounded-lg shadow p-6 space-y-4">
          <h2 className="text-lg font-semibold text-gray-900">Source Information</h2>

          <div className="grid grid-cols-1 md:grid-cols-2 gap-4">
            {/* Goods Receipt */}
            <div>
              <label className="block text-sm font-medium text-gray-700 mb-1">
                Goods Receipt <span className="text-red-500">*</span>
              </label>
              <select
                value={formData.goods_receipt_id}
                onChange={(e) => setFormData({ ...formData, goods_receipt_id: e.target.value })}
                className={`w-full px-3 py-2 border rounded-md focus:ring-2 focus:ring-blue-500 focus:border-transparent ${
                  errors.goods_receipt_id ? 'border-red-500' : 'border-gray-300'
                }`}
              >
                <option value="">Select a goods receipt</option>
                {goodsReceiptsData?.map((gr: GoodsReceipt) => (
                  <option key={gr.id} value={gr.id}>
                    {gr.receipt_number} - {gr.supplier?.name || 'Unknown'} ({formatIndianDate(gr.receipt_date)})
                  </option>
                ))}
              </select>
              {errors.goods_receipt_id && <p className="text-red-500 text-sm mt-1">{errors.goods_receipt_id}</p>}
            </div>

            {/* Processing Date */}
            <div>
              <label className="block text-sm font-medium text-gray-700 mb-1">
                Processing Date <span className="text-red-500">*</span>
              </label>
              <input
                type="date"
                value={formData.processing_date}
                onChange={(e) => setFormData({ ...formData, processing_date: e.target.value })}
                className="w-full px-3 py-2 border border-gray-300 rounded-md focus:ring-2 focus:ring-blue-500 focus:border-transparent"
              />
            </div>

            {/* Raw Material Type */}
            <div>
              <label className="block text-sm font-medium text-gray-700 mb-1">
                Raw Material Type <span className="text-red-500">*</span>
              </label>
              <select
                value={formData.raw_material_type}
                onChange={(e) => setFormData({ ...formData, raw_material_type: e.target.value })}
                className="w-full px-3 py-2 border border-gray-300 rounded-md focus:ring-2 focus:ring-blue-500 focus:border-transparent"
              >
                <option value="milk">Milk</option>
                <option value="cream">Cream</option>
                <option value="curd">Curd</option>
                <option value="other">Other</option>
              </select>
            </div>

            {/* Raw Unit */}
            <div>
              <label className="block text-sm font-medium text-gray-700 mb-1">
                Unit
              </label>
              <select
                value={formData.raw_unit}
                onChange={(e) => setFormData({ ...formData, raw_unit: e.target.value })}
                className="w-full px-3 py-2 border border-gray-300 rounded-md focus:ring-2 focus:ring-blue-500 focus:border-transparent"
              >
                <option value="liters">Liters</option>
                <option value="kg">Kilograms</option>
              </select>
            </div>
          </div>
        </div>

        {/* Input Quantity & Wastage */}
        <div className="bg-white rounded-lg shadow p-6 space-y-4">
          <h2 className="text-lg font-semibold text-gray-900">Input & Wastage</h2>

          <div className="grid grid-cols-1 md:grid-cols-3 gap-4">
            {/* Raw Quantity */}
            <div>
              <label className="block text-sm font-medium text-gray-700 mb-1">
                Raw Quantity <span className="text-red-500">*</span>
              </label>
              <input
                type="number"
                step="0.001"
                min="0"
                value={formData.raw_quantity}
                onChange={(e) => setFormData({ ...formData, raw_quantity: parseFloat(e.target.value) || 0 })}
                className={`w-full px-3 py-2 border rounded-md focus:ring-2 focus:ring-blue-500 focus:border-transparent ${
                  errors.raw_quantity ? 'border-red-500' : 'border-gray-300'
                }`}
              />
              {errors.raw_quantity && <p className="text-red-500 text-sm mt-1">{errors.raw_quantity}</p>}
            </div>

            {/* Wastage Quantity */}
            <div>
              <label className="block text-sm font-medium text-gray-700 mb-1">
                Wastage Quantity
              </label>
              <input
                type="number"
                step="0.001"
                min="0"
                value={formData.wastage_quantity}
                onChange={(e) => setFormData({ ...formData, wastage_quantity: parseFloat(e.target.value) || 0 })}
                className="w-full px-3 py-2 border border-gray-300 rounded-md focus:ring-2 focus:ring-blue-500 focus:border-transparent"
              />
            </div>

            {/* Wastage Percentage (auto-calculated) */}
            <div>
              <label className="block text-sm font-medium text-gray-700 mb-1">
                Wastage %
              </label>
              <input
                type="number"
                step="0.01"
                min="0"
                max="100"
                value={formData.wastage_percentage}
                readOnly
                className="w-full px-3 py-2 border border-gray-200 rounded-md bg-gray-50"
              />
            </div>

            {/* Wastage Reason */}
            <div className="md:col-span-3">
              <label className="block text-sm font-medium text-gray-700 mb-1">
                Wastage Reason
              </label>
              <input
                type="text"
                value={formData.wastage_reason}
                onChange={(e) => setFormData({ ...formData, wastage_reason: e.target.value })}
                placeholder="e.g., Spillage during transfer, Quality rejection"
                className="w-full px-3 py-2 border border-gray-300 rounded-md focus:ring-2 focus:ring-blue-500 focus:border-transparent"
              />
            </div>
          </div>

          {formData.wastage_percentage > 20 && (
            <div className="flex items-center gap-2 p-3 bg-yellow-50 border border-yellow-200 rounded-md">
              <AlertCircle className="h-5 w-5 text-yellow-600" />
              <span className="text-sm text-yellow-800">High wastage detected ({formData.wastage_percentage.toFixed(1)}%). Please provide a reason.</span>
            </div>
          )}
        </div>

        {/* Output Products */}
        <div className="bg-white rounded-lg shadow p-6 space-y-4">
          <div className="flex items-center justify-between">
            <h2 className="text-lg font-semibold text-gray-900">Output Products</h2>
            <button
              type="button"
              onClick={addOutput}
              className="inline-flex items-center px-3 py-1.5 border border-blue-600 text-blue-600 rounded-md hover:bg-blue-50 text-sm"
            >
              <Plus className="h-4 w-4 mr-1" />
              Add Output
            </button>
          </div>

          {errors.outputs && (
            <div className="flex items-center gap-2 p-3 bg-red-50 border border-red-200 rounded-md">
              <AlertCircle className="h-5 w-5 text-red-600" />
              <span className="text-sm text-red-800">{errors.outputs}</span>
            </div>
          )}

          <div className="space-y-4">
            {outputs.map((output, index) => (
              <div key={index} className="p-4 border border-gray-200 rounded-lg space-y-3">
                <div className="flex items-center justify-between">
                  <span className="font-medium text-gray-700">Output #{index + 1}</span>
                  {outputs.length > 1 && (
                    <button
                      type="button"
                      onClick={() => removeOutput(index)}
                      className="text-red-600 hover:text-red-800"
                    >
                      <Trash2 className="h-4 w-4" />
                    </button>
                  )}
                </div>

                <div className="grid grid-cols-1 md:grid-cols-4 gap-3">
                  {/* Product Selection */}
                  <div className="md:col-span-2">
                    <label className="block text-xs font-medium text-gray-600 mb-1">Product</label>
                    <select
                      value={output.product_variant_id}
                      onChange={(e) => updateOutput(index, 'product_variant_id', e.target.value)}
                      className="w-full px-3 py-2 border border-gray-300 rounded-md focus:ring-2 focus:ring-blue-500 focus:border-transparent text-sm"
                    >
                      <option value="">Select product</option>
                      {productVariantsData?.map((pv: ProductVariant) => (
                        <option key={pv.id} value={pv.id}>
                          {pv.name} ({pv.sku})
                        </option>
                      ))}
                    </select>
                  </div>

                  {/* Output Quantity */}
                  <div>
                    <label className="block text-xs font-medium text-gray-600 mb-1">Quantity</label>
                    <input
                      type="number"
                      step="0.001"
                      min="0"
                      value={output.output_quantity}
                      onChange={(e) => updateOutput(index, 'output_quantity', parseFloat(e.target.value) || 0)}
                      className="w-full px-3 py-2 border border-gray-300 rounded-md focus:ring-2 focus:ring-blue-500 focus:border-transparent text-sm"
                    />
                  </div>

                  {/* Unit */}
                  <div>
                    <label className="block text-xs font-medium text-gray-600 mb-1">Unit</label>
                    <select
                      value={output.unit}
                      onChange={(e) => updateOutput(index, 'unit', e.target.value)}
                      className="w-full px-3 py-2 border border-gray-300 rounded-md focus:ring-2 focus:ring-blue-500 focus:border-transparent text-sm"
                    >
                      <option value="liters">Liters</option>
                      <option value="kg">Kilograms</option>
                      <option value="packages">Packages</option>
                      <option value="units">Units</option>
                    </select>
                  </div>
                </div>

                <div className="grid grid-cols-1 md:grid-cols-2 gap-3">
                  {/* Conversion Rate */}
                  <div>
                    <label className="block text-xs font-medium text-gray-600 mb-1">
                      Conversion Rate (auto-calculated)
                    </label>
                    <input
                      type="number"
                      step="0.0001"
                      value={output.conversion_rate}
                      onChange={(e) => updateOutput(index, 'conversion_rate', parseFloat(e.target.value) || 0)}
                      className="w-full px-3 py-2 border border-gray-200 rounded-md bg-gray-50 text-sm"
                    />
                    <p className="text-xs text-gray-500 mt-1">
                      {output.conversion_rate > 0 ? `${output.conversion_rate.toFixed(4)} ${formData.raw_unit} per ${output.unit}` : ''}
                    </p>
                  </div>

                  {/* Notes */}
                  <div>
                    <label className="block text-xs font-medium text-gray-600 mb-1">Notes</label>
                    <input
                      type="text"
                      value={output.notes}
                      onChange={(e) => updateOutput(index, 'notes', e.target.value)}
                      placeholder="Optional notes"
                      className="w-full px-3 py-2 border border-gray-300 rounded-md focus:ring-2 focus:ring-blue-500 focus:border-transparent text-sm"
                    />
                  </div>
                </div>
              </div>
            ))}
          </div>
        </div>

        {/* Processing Notes */}
        <div className="bg-white rounded-lg shadow p-6 space-y-4">
          <h2 className="text-lg font-semibold text-gray-900">Additional Notes</h2>
          <textarea
            value={formData.processing_notes}
            onChange={(e) => setFormData({ ...formData, processing_notes: e.target.value })}
            rows={3}
            placeholder="Additional notes about this processing batch..."
            className="w-full px-3 py-2 border border-gray-300 rounded-md focus:ring-2 focus:ring-blue-500 focus:border-transparent"
          />
        </div>

        {/* Summary */}
        <div className="bg-blue-50 rounded-lg p-6 border border-blue-200">
          <h3 className="font-semibold text-gray-900 mb-4">Processing Summary</h3>
          <div className="grid grid-cols-2 md:grid-cols-4 gap-4">
            <div>
              <p className="text-sm text-gray-600">Raw Input</p>
              <p className="text-xl font-bold text-gray-900">{formData.raw_quantity} {formData.raw_unit}</p>
            </div>
            <div>
              <p className="text-sm text-gray-600">Wastage</p>
              <p className="text-xl font-bold text-orange-600">{formData.wastage_quantity} ({formData.wastage_percentage.toFixed(1)}%)</p>
            </div>
            <div>
              <p className="text-sm text-gray-600">Total Output</p>
              <p className="text-xl font-bold text-green-600">{getTotalOutput().toFixed(2)}</p>
            </div>
            <div>
              <p className="text-sm text-gray-600">Efficiency</p>
              <p className="text-xl font-bold text-blue-600">{getEfficiency().toFixed(1)}%</p>
            </div>
          </div>
        </div>

        {/* Actions */}
        <div className="flex items-center gap-3">
          <button
            type="submit"
            disabled={isLoading}
            className="px-6 py-2 bg-blue-600 text-white rounded-md hover:bg-blue-700 disabled:opacity-50 font-medium"
          >
            {isLoading ? (
              <>
                <Loader className="h-4 w-4 inline mr-2 animate-spin" />
                {isEditMode ? 'Updating...' : 'Creating...'}
              </>
            ) : isEditMode ? (
              'Update Processing'
            ) : (
              'Create Processing'
            )}
          </button>
          <button
            type="button"
            onClick={() => navigate('/purchase/processing')}
            className="px-6 py-2 border border-gray-300 text-gray-700 rounded-md hover:bg-gray-50 font-medium"
          >
            Cancel
          </button>
        </div>
      </form>
    </div>
  );
};

export default RawMaterialProcessingFormPage;
