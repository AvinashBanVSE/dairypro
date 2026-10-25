import React, { useState, useEffect } from 'react';
import { useNavigate, useParams } from 'react-router-dom';
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import apiService from '@/services/api';
import { useAuthStore } from '@/store/authStore';
import { ArrowLeft, Plus, Trash2, Loader } from 'lucide-react';

interface GoodsReceiptItem {
  product_variant_id: string;
  raw_material_type: string;
  item_description: string;
  quantity_received: number;
  unit: string;
  unit_cost: number;
  quality_notes: string;
  notes: string;
}

interface ExistingGoodsReceipt {
  id: string;
  receipt_number: string;
  supplier_id: string;
  purchase_order_id?: string;
  receipt_date: string;
  notes?: string;
  items: GoodsReceiptItem[];
  status: string;
}

interface Supplier {
  id: string;
  name: string;
  supplier_code: string;
}

interface ProductVariant {
  id: string;
  name: string;
  sku: string;
}

const GoodsReceiptFormPage: React.FC = () => {
  const navigate = useNavigate();
  const { id } = useParams<{ id?: string }>();
  const { user, selectedBranchId } = useAuthStore();
  const queryClient = useQueryClient();
  const isEditMode = !!id;
  // Staff are branch-locked via user.branch_id; owners via selectedBranchId.
  const branchScope = user?.branch_id ?? selectedBranchId ?? 'all';

  const [formData, setFormData] = useState({
    supplier_id: '',
    purchase_order_id: '',
    receipt_date: new Date().toISOString().split('T')[0],
    notes: '',
    items: [
      {
        product_variant_id: '',
        raw_material_type: '',
        item_description: '',
        quantity_received: 0,
        unit: 'kg',
        unit_cost: 0,
        quality_notes: '',
        notes: '',
      },
    ],
  });

  const [errors, setErrors] = useState<Record<string, string>>({});

  // Fetch suppliers
  const { data: suppliersData } = useQuery<Supplier[]>({
    queryKey: ['suppliers', branchScope],
    queryFn: async () => {
      const response = await apiService.get<any>('/suppliers', { per_page: 100 });
      return (response.data as any)?.data || [];
    },
  });

  // Fetch products (instead of product-variants which doesn't exist)
  const { data: productsData } = useQuery<ProductVariant[]>({
    queryKey: ['products-for-receipt', branchScope],
    queryFn: async () => {
      const response = await apiService.get<any>('/products', { per_page: 100 });
      // Map products to variant format for compatibility
      const products = (response.data as any)?.data || [];
      return products.map((p: any) => ({
        id: p.id,
        name: p.name,
        sku: p.sku || p.code || 'N/A'
      }));
    },
  });

  // Fetch existing goods receipt if editing
  const { data: existingReceipt, isLoading: isLoadingReceipt } = useQuery<ExistingGoodsReceipt | null>({
    queryKey: ['goods-receipt', id],
    queryFn: async () => {
      if (!id) return null;
      const response = await apiService.get<any>(`/goods-receipts/${id}`);
      return (response.data as ExistingGoodsReceipt) || null;
    },
    enabled: isEditMode,
  });

  // Populate form when editing
  useEffect(() => {
    if (existingReceipt && isEditMode) {
      setFormData({
        supplier_id: existingReceipt.supplier_id,
        purchase_order_id: existingReceipt.purchase_order_id || '',
        receipt_date: existingReceipt.receipt_date,
        notes: existingReceipt.notes || '',
        items: existingReceipt.items || [
          {
            product_variant_id: '',
            raw_material_type: '',
            item_description: '',
            quantity_received: 0,
            unit: 'kg',
            unit_cost: 0,
            quality_notes: '',
            notes: '',
          },
        ],
      });
    }
  }, [existingReceipt, isEditMode]);

  // Create mutation
  const createMutation = useMutation({
    mutationFn: async (data: any) => {
      const response = await apiService.post('/goods-receipts', data);
      return response.data;
    },
    onSuccess: () => {
      queryClient.invalidateQueries({ queryKey: ['goods-receipts'] });
      navigate('/purchase/receipts');
    },
  });

  // Update mutation
  const updateMutation = useMutation({
    mutationFn: async (data: any) => {
      const response = await apiService.put(`/goods-receipts/${id}`, data);
      return response.data;
    },
    onSuccess: () => {
      queryClient.invalidateQueries({ queryKey: ['goods-receipts'] });
      navigate('/purchase/receipts');
    },
  });

  const handleSubmit = async (e: React.FormEvent) => {
    e.preventDefault();
    setErrors({});

    // Validate
    if (!formData.supplier_id) {
      setErrors({ supplier_id: 'Supplier is required' });
      return;
    }

    if (formData.items.length === 0) {
      setErrors({ items: 'At least one item is required' });
      return;
    }

    const submitData = {
      ...formData,
      branch_id: selectedBranchId,
    };

    if (isEditMode) {
      updateMutation.mutate(submitData);
    } else {
      createMutation.mutate(submitData);
    }
  };

  const handleItemChange = (index: number, field: string, value: any) => {
    const newItems = [...formData.items];
    newItems[index] = { ...newItems[index], [field]: value };
    setFormData({ ...formData, items: newItems });
  };

  const addItem = () => {
    setFormData({
      ...formData,
      items: [
        ...formData.items,
        {
          product_variant_id: '',
          raw_material_type: '',
          item_description: '',
          quantity_received: 0,
          unit: 'kg',
          unit_cost: 0,
          quality_notes: '',
          notes: '',
        },
      ],
    });
  };

  const removeItem = (index: number) => {
    if (formData.items.length > 1) {
      setFormData({
        ...formData,
        items: formData.items.filter((_, i) => i !== index),
      });
    }
  };

  const calculateTotal = () => {
    return formData.items.reduce((sum, item) => sum + item.quantity_received * item.unit_cost, 0);
  };

  if (isLoadingReceipt) {
    return (
      <div className="flex items-center justify-center h-64">
        <Loader className="h-8 w-8 animate-spin text-blue-600" />
      </div>
    );
  }

  const isLoading = createMutation.isPending || updateMutation.isPending;

  // Goods receipts are branch-specific - require a selected branch
  if (!selectedBranchId) {
    return (
      <div className="space-y-6">
        <div className="bg-white rounded-xl border border-gray-200 p-8 text-center">
          <h2 className="text-lg font-semibold text-gray-900 mb-2">Branch Selection Required</h2>
          <p className="text-gray-600 mb-4">Please select a branch to create or edit a goods receipt.</p>
          <button
            onClick={() => navigate('/purchase/receipts')}
            className="btn-secondary btn-md"
          >
            Back to Goods Receipts
          </button>
        </div>
      </div>
    )
  }

  return (
    <div className="space-y-6">
      {/* Header */}
      <div className="flex items-center gap-4">
        <button
          onClick={() => navigate('/purchase/receipts')}
          className="p-2 hover:bg-gray-100 rounded-lg"
        >
          <ArrowLeft className="h-5 w-5" />
        </button>
        <div>
          <h1 className="text-3xl font-bold text-gray-900">
            {isEditMode ? 'Edit Goods Receipt' : 'New Goods Receipt'}
          </h1>
          <p className="text-gray-600">
            {isEditMode ? 'Update receipt details' : 'Create a new goods receipt to add inventory'}
          </p>
        </div>
      </div>

      {/* Form */}
      <form onSubmit={handleSubmit} className="space-y-6">
        {/* Basic Info */}
        <div className="bg-white rounded-lg shadow p-6 space-y-4">
          <h2 className="text-lg font-semibold text-gray-900">Receipt Information</h2>

          <div className="grid grid-cols-1 md:grid-cols-2 gap-4">
            {/* Supplier */}
            <div>
              <label className="block text-sm font-medium text-gray-700 mb-1">
                Supplier <span className="text-red-500">*</span>
              </label>
              <select
                value={formData.supplier_id}
                onChange={(e) => setFormData({ ...formData, supplier_id: e.target.value })}
                className={`w-full px-3 py-2 border rounded-md focus:ring-2 focus:ring-blue-500 focus:border-transparent ${
                  errors.supplier_id ? 'border-red-500' : 'border-gray-300'
                }`}
              >
                <option value="">Select a supplier</option>
                {suppliersData?.map((supplier: Supplier) => (
                  <option key={supplier.id} value={supplier.id}>
                    {supplier.name} ({supplier.supplier_code})
                  </option>
                ))}
              </select>
              {errors.supplier_id && <p className="text-red-500 text-sm mt-1">{errors.supplier_id}</p>}
            </div>

            {/* Receipt Date */}
            <div>
              <label className="block text-sm font-medium text-gray-700 mb-1">
                Receipt Date <span className="text-red-500">*</span>
              </label>
              <input
                type="date"
                value={formData.receipt_date}
                onChange={(e) => setFormData({ ...formData, receipt_date: e.target.value })}
                className="w-full px-3 py-2 border border-gray-300 rounded-md focus:ring-2 focus:ring-blue-500 focus:border-transparent"
              />
            </div>

            {/* Purchase Order (Optional) */}
            <div className="md:col-span-2">
              <label className="block text-sm font-medium text-gray-700 mb-1">
                Purchase Order (Optional)
              </label>
              <input
                type="text"
                placeholder="PO number or reference"
                value={formData.purchase_order_id}
                onChange={(e) => setFormData({ ...formData, purchase_order_id: e.target.value })}
                className="w-full px-3 py-2 border border-gray-300 rounded-md focus:ring-2 focus:ring-blue-500 focus:border-transparent"
              />
            </div>

            {/* Notes */}
            <div className="md:col-span-2">
              <label className="block text-sm font-medium text-gray-700 mb-1">Notes</label>
              <textarea
                value={formData.notes}
                onChange={(e) => setFormData({ ...formData, notes: e.target.value })}
                rows={3}
                className="w-full px-3 py-2 border border-gray-300 rounded-md focus:ring-2 focus:ring-blue-500 focus:border-transparent"
                placeholder="Additional notes about this receipt..."
              />
            </div>
          </div>
        </div>

        {/* Items */}
        <div className="bg-white rounded-lg shadow p-6 space-y-4">
          <div className="flex items-center justify-between">
            <h2 className="text-lg font-semibold text-gray-900">Items</h2>
            <button
              type="button"
              onClick={addItem}
              className="inline-flex items-center px-3 py-1 border border-transparent rounded-md shadow-sm text-sm font-medium text-white bg-blue-600 hover:bg-blue-700"
            >
              <Plus className="h-4 w-4 mr-1" />
              Add Item
            </button>
          </div>

          {errors.items && <p className="text-red-500 text-sm">{errors.items}</p>}

          <div className="space-y-4">
            {formData.items.map((item, index) => (
              <div key={index} className="border border-gray-200 rounded-lg p-4 space-y-3">
                <div className="flex items-center justify-between mb-3">
                  <h3 className="font-medium text-gray-900">Item {index + 1}</h3>
                  {formData.items.length > 1 && (
                    <button
                      type="button"
                      onClick={() => removeItem(index)}
                      className="text-red-600 hover:text-red-900"
                    >
                      <Trash2 className="h-4 w-4" />
                    </button>
                  )}
                </div>

                <div className="grid grid-cols-1 md:grid-cols-2 gap-3">
                  {/* Product Variant or Raw Material */}
                  <div>
                    <label className="block text-sm font-medium text-gray-700 mb-1">
                      Product Variant (Optional)
                    </label>
                    <select
                      value={item.product_variant_id || ''}
                      onChange={(e) => handleItemChange(index, 'product_variant_id', e.target.value)}
                      className="w-full px-3 py-2 border border-gray-300 rounded-md focus:ring-2 focus:ring-blue-500 focus:border-transparent"
                    >
                      <option value="">Select product</option>
                      {productsData?.map((product: ProductVariant) => (
                        <option key={product.id} value={product.id}>
                          {product.name} ({product.sku})
                        </option>
                      ))}
                    </select>
                  </div>

                  {/* Raw Material Type */}
                  <div>
                    <label className="block text-sm font-medium text-gray-700 mb-1">
                      Raw Material Type (Optional)
                    </label>
                    <input
                      type="text"
                      value={item.raw_material_type || ''}
                      onChange={(e) => handleItemChange(index, 'raw_material_type', e.target.value)}
                      placeholder="e.g., Milk, Cream, etc."
                      className="w-full px-3 py-2 border border-gray-300 rounded-md focus:ring-2 focus:ring-blue-500 focus:border-transparent"
                    />
                  </div>

                  {/* Item Description */}
                  <div className="md:col-span-2">
                    <label className="block text-sm font-medium text-gray-700 mb-1">
                      Item Description <span className="text-red-500">*</span>
                    </label>
                    <input
                      type="text"
                      value={item.item_description}
                      onChange={(e) => handleItemChange(index, 'item_description', e.target.value)}
                      placeholder="e.g., Fresh Milk 1L"
                      className="w-full px-3 py-2 border border-gray-300 rounded-md focus:ring-2 focus:ring-blue-500 focus:border-transparent"
                    />
                  </div>

                  {/* Quantity */}
                  <div>
                    <label className="block text-sm font-medium text-gray-700 mb-1">
                      Quantity <span className="text-red-500">*</span>
                    </label>
                    <input
                      type="number"
                      step="0.001"
                      value={item.quantity_received}
                      onChange={(e) => handleItemChange(index, 'quantity_received', parseFloat(e.target.value) || 0)}
                      className="w-full px-3 py-2 border border-gray-300 rounded-md focus:ring-2 focus:ring-blue-500 focus:border-transparent"
                    />
                  </div>

                  {/* Unit */}
                  <div>
                    <label className="block text-sm font-medium text-gray-700 mb-1">
                      Unit <span className="text-red-500">*</span>
                    </label>
                    <select
                      value={item.unit}
                      onChange={(e) => handleItemChange(index, 'unit', e.target.value)}
                      className="w-full px-3 py-2 border border-gray-300 rounded-md focus:ring-2 focus:ring-blue-500 focus:border-transparent"
                    >
                      <option value="kg">kg</option>
                      <option value="liter">Liter</option>
                      <option value="pieces">Pieces</option>
                      <option value="box">Box</option>
                      <option value="carton">Carton</option>
                      <option value="other">Other</option>
                    </select>
                  </div>

                  {/* Unit Cost */}
                  <div>
                    <label className="block text-sm font-medium text-gray-700 mb-1">
                      Unit Cost <span className="text-red-500">*</span>
                    </label>
                    <input
                      type="number"
                      step="0.01"
                      value={item.unit_cost}
                      onChange={(e) => handleItemChange(index, 'unit_cost', parseFloat(e.target.value) || 0)}
                      className="w-full px-3 py-2 border border-gray-300 rounded-md focus:ring-2 focus:ring-blue-500 focus:border-transparent"
                    />
                  </div>

                  {/* Line Total */}
                  <div>
                    <label className="block text-sm font-medium text-gray-700 mb-1">Line Total</label>
                    <div className="px-3 py-2 bg-gray-50 border border-gray-300 rounded-md text-gray-900 font-medium">
                      ₹{(item.quantity_received * item.unit_cost).toFixed(2)}
                    </div>
                  </div>

                  {/* Quality Notes */}
                  <div className="md:col-span-2">
                    <label className="block text-sm font-medium text-gray-700 mb-1">Quality Notes</label>
                    <input
                      type="text"
                      value={item.quality_notes || ''}
                      onChange={(e) => handleItemChange(index, 'quality_notes', e.target.value)}
                      placeholder="e.g., Good condition, no damage"
                      className="w-full px-3 py-2 border border-gray-300 rounded-md focus:ring-2 focus:ring-blue-500 focus:border-transparent"
                    />
                  </div>

                  {/* Item Notes */}
                  <div className="md:col-span-2">
                    <label className="block text-sm font-medium text-gray-700 mb-1">Notes</label>
                    <input
                      type="text"
                      value={item.notes || ''}
                      onChange={(e) => handleItemChange(index, 'notes', e.target.value)}
                      placeholder="Additional notes for this item"
                      className="w-full px-3 py-2 border border-gray-300 rounded-md focus:ring-2 focus:ring-blue-500 focus:border-transparent"
                    />
                  </div>
                </div>
              </div>
            ))}
          </div>
        </div>

        {/* Summary */}
        <div className="bg-blue-50 rounded-lg p-6 border border-blue-200">
          <div className="flex items-center justify-between">
            <div>
              <p className="text-sm text-gray-600">Total Items: {formData.items.length}</p>
              <p className="text-2xl font-bold text-gray-900">
                Total Amount: ₹{calculateTotal().toFixed(2)}
              </p>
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
              'Update Receipt'
            ) : (
              'Create Receipt'
            )}
          </button>
          <button
            type="button"
            onClick={() => navigate('/purchase/receipts')}
            className="px-6 py-2 border border-gray-300 text-gray-700 rounded-md hover:bg-gray-50 font-medium"
          >
            Cancel
          </button>
        </div>
      </form>
    </div>
  );
};

export default GoodsReceiptFormPage;
