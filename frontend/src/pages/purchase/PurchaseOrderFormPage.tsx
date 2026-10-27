import React, { useEffect, useState } from 'react';
import { useNavigate, useParams } from 'react-router-dom';
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import apiService from '@/services/api';
import { useAuthStore } from '@/store/authStore';
import { getTodayLocal, toDateOnlyLocal } from '@/utils/dateUtils';
import { ArrowLeft, Plus, Trash2, Loader } from 'lucide-react';

interface Supplier {
  id: string;
  name: string;
  supplier_code: string;
}

interface Product {
  id: string;
  name: string;
  sku: string;
  retail_price?: number | null;
  wholesale_price?: number | null;
  purchase_price?: number | null;
  content_unit?: string | null;
  content_quantity?: number | null;
  packaging_type?: string | null;
}


const PurchaseOrderFormPage: React.FC = () => {
  const navigate = useNavigate();
  const { id } = useParams<{ id?: string }>();
  const { user, selectedBranchId } = useAuthStore();
  const queryClient = useQueryClient();
  const isEditMode = !!id;
  // Staff are branch-locked via user.branch_id; owners via selectedBranchId.
  const branchScope = user?.branch_id ?? selectedBranchId ?? 'all';

  const [formData, setFormData] = useState({
    supplier_id: '',
    order_date: getTodayLocal(),
    expected_delivery_date: '',
    notes: '',
    items: [
      {
        product_variant_id: '',
        item_description: '',
        quantity_ordered: 1,
        unit: 'pieces',
        unit_cost: 0,
        notes: '',
      },
    ],
  });

  const [errors, setErrors] = useState<Record<string, string>>({});

  // Fetch suppliers
  const { data: suppliersData } = useQuery<Supplier[]>({
    queryKey: ['suppliers-for-order', branchScope],
    queryFn: async () => {
      const response = await apiService.get<any>('/suppliers', { per_page: 100 });
      return (response.data as any)?.data || [];
    },
  });

  // Fetch products
  const { data: productsData } = useQuery<Product[]>({
    queryKey: ['products-for-order', branchScope],
    queryFn: async () => {
      const response = await apiService.get<any>('/products', { per_page: 100 });
      const products = (response.data as any)?.data || [];
      return products.map((p: any) => ({
        id: p.id,
        name: p.name,
        sku: p.sku || p.code || 'N/A',
        retail_price: p.retail_price ?? null,
        wholesale_price: p.wholesale_price ?? null,
        purchase_price: p.purchase_price ?? null,
        content_unit: p.content_unit ?? null,
        content_quantity: p.content_quantity ?? null,
        packaging_type: p.packaging_type ?? null,
      }));
    },
  });

  // When editing, load the existing PO so we can (a) hydrate the form and
  // (b) enforce the "cannot edit a submitted PO" rule client-side. If the PO
  // is not in draft status we redirect to the read-only details page.
  const [existingStatus, setExistingStatus] = useState<string>('');
  const [loaded, setLoaded] = useState(!isEditMode);

  const { data: existingPO } = useQuery<any>({
    queryKey: ['purchase-orders', id, 'edit'],
    queryFn: async () => {
      const response = await apiService.get<any>(`/purchase-orders/${id}`);
      return response.data?.data;
    },
    enabled: isEditMode,
    retry: false,
  });

  useEffect(() => {
    if (!isEditMode || !existingPO) return;
    setExistingStatus(existingPO.status || '');

    // Hydrate the form from the loaded PO.
    setFormData({
      supplier_id: existingPO.supplier_id || '',
      order_date: toDateOnlyLocal(existingPO.order_date) || getTodayLocal(),
      expected_delivery_date: toDateOnlyLocal(existingPO.expected_delivery_date),
      notes: existingPO.notes || '',
      items: (existingPO.items || []).map((item: any) => ({
        product_variant_id: item.product_variant_id || '',
        item_description: item.product_variant?.name || item.item_description || '',
        quantity_ordered: item.quantity_ordered,
        unit: item.unit,
        unit_cost: item.unit_cost,
        notes: item.notes || '',
      })),
    });
    setLoaded(true);
  }, [existingPO, isEditMode]);

  // Redirect non-draft POs away from the edit form to the read-only view.
  useEffect(() => {
    if (isEditMode && loaded && existingStatus && existingStatus !== 'draft') {
      navigate(`/purchase/orders/${id}`, { replace: true });
    }
  }, [isEditMode, loaded, existingStatus, id, navigate]);

  // Create mutation
  const createMutation = useMutation({
    mutationFn: async (data: any) => {
      const response = await apiService.post('/purchase-orders', data);
      return response.data;
    },
    onSuccess: () => {
      queryClient.invalidateQueries({ queryKey: ['purchase-orders'] });
      navigate('/purchase/orders');
    },
  });

  // Update mutation
  const updateMutation = useMutation({
    mutationFn: async (data: any) => {
      const response = await apiService.put(`/purchase-orders/${id}`, data);
      return response.data;
    },
    onSuccess: () => {
      queryClient.invalidateQueries({ queryKey: ['purchase-orders'] });
      navigate('/purchase/orders');
    },
  });

  const handleSubmit = async (e: React.FormEvent) => {
    e.preventDefault();
    setErrors({});

    const today = getTodayLocal();
    const newErrors: Record<string, string> = {};

    // Rule 1: order date must not be earlier than today. In edit mode the order
    // date is immutable and may legitimately be historical, so it is not re-checked.
    if (!isEditMode && formData.order_date && formData.order_date < today) {
      newErrors.order_date = 'Order date cannot be in the past';
    }

    // Rule 3 + Rule 2: expected delivery date must be >= order date and >= today.
    // In edit mode, an unchanged historical value already on the order is preserved
    // (rule 6), so only reject a delivery date that is actually being changed.
    if (formData.expected_delivery_date) {
      const existingDelivery = isEditMode ? toDateOnlyLocal(existingPO?.expected_delivery_date) : '';
      const unchanged = existingDelivery === formData.expected_delivery_date;
      if (formData.order_date && formData.expected_delivery_date < formData.order_date) {
        newErrors.expected_delivery_date = 'Expected delivery date cannot be before order date';
      } else if (formData.expected_delivery_date < today && !unchanged) {
        newErrors.expected_delivery_date = 'Expected delivery date cannot be in the past';
      }
    }

    if (!formData.supplier_id) {
      newErrors.supplier_id = 'Supplier is required';
    }

    if (formData.items.length === 0) {
      newErrors.items = 'At least one item is required';
    }

    formData.items.forEach((item, index) => {
      if (!item.product_variant_id) {
        newErrors[`item_${index}_product`] = 'Select a product';
      }
      if (!item.quantity_ordered || item.quantity_ordered < 1) {
        newErrors[`item_${index}_qty`] = 'Quantity must be at least 1';
      }
      if (!item.unit_cost || item.unit_cost <= 0) {
        newErrors[`item_${index}_cost`] = 'Enter a valid unit price';
      }
    });

    if (Object.keys(newErrors).length > 0) {
      setErrors(newErrors);
      return;
    }

    // Transform items to match backend API expectations
    const submitData: Record<string, any> = {
      expected_delivery_date: formData.expected_delivery_date || null,
      notes: formData.notes,
      branch_id: selectedBranchId,
      items: formData.items.map(item => ({
        product_variant_id: item.product_variant_id || null,
        item_description: item.item_description,
        quantity_ordered: item.quantity_ordered,
        unit: item.unit,
        unit_cost: item.unit_cost,
        notes: item.notes || null,
      })),
    };

    if (isEditMode) {
      // Supplier and order date are immutable after creation (Decision 3.2);
      // they must not be sent or silently dropped by the backend.
      updateMutation.mutate(submitData);
    } else {
      submitData.supplier_id = formData.supplier_id;
      submitData.order_date = formData.order_date;
      createMutation.mutate(submitData);
    }
  };

  const handleItemChange = (index: number, field: string, value: any) => {
    setFormData(prev => {
      const newItems = [...prev.items];
      const item = { ...newItems[index], [field]: value };

      // When a product is selected, set the description and auto-populate the
      // suggested unit cost from the product's maintained Default Purchase Price.
      // The user may still override the cost afterwards (Decision 3.1).
      if (field === 'product_variant_id') {
        const product = (productsData || []).find(p => p.id === value);
        if (product) {
          item.item_description = product.name;
          // Only auto-fill when a purchase price exists; otherwise leave manual.
          if (product.purchase_price && product.purchase_price > 0) {
            item.unit_cost = product.purchase_price;
          }
        } else {
          // Product cleared: remove stale description and suggested cost.
          item.item_description = '';
          item.unit_cost = 0;
        }
      }

      newItems[index] = item;
      return { ...prev, items: newItems };
    });
  };

  const addItem = () => {
    setFormData(prev => ({
      ...prev,
      items: [
        ...prev.items,
        {
          product_variant_id: '',
          item_description: '',
          quantity_ordered: 1,
          unit: 'pieces',
          unit_cost: 0,
          notes: '',
        },
      ],
    }));
  };

  const removeItem = (index: number) => {
    setFormData(prev => ({
      ...prev,
      items: prev.items.length > 1 ? prev.items.filter((_, i) => i !== index) : prev.items,
    }));
  };

  const calculateTotal = () => {
    return formData.items.reduce((sum, item) => sum + item.quantity_ordered * item.unit_cost, 0);
  };

  const isLoading = createMutation.isPending || updateMutation.isPending;

  // Purchase orders are branch-specific - require a selected branch
  if (!selectedBranchId) {
    return (
      <div className="space-y-6">
        <div className="bg-white rounded-xl border border-gray-200 p-8 text-center">
          <h2 className="text-lg font-semibold text-gray-900 mb-2">Branch Selection Required</h2>
          <p className="text-gray-600 mb-4">Please select a branch to create or edit a purchase order.</p>
          <button
            onClick={() => navigate('/purchase/orders')}
            className="btn-secondary btn-md"
          >
            Back to Purchase Orders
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
          onClick={() => navigate('/purchase/orders')}
          className="p-2 hover:bg-gray-100 rounded-lg"
        >
          <ArrowLeft className="h-5 w-5" />
        </button>
        <div>
          <h1 className="text-3xl font-bold text-gray-900">
            {isEditMode ? 'Edit Purchase Order' : 'New Purchase Order'}
          </h1>
          <p className="text-gray-600">
            {isEditMode ? 'Update order details' : 'Create a new purchase order'}
          </p>
        </div>
      </div>

      {/* Form */}
      <form onSubmit={handleSubmit} className="space-y-6">
        {/* Basic Info */}
        <div className="bg-white rounded-lg shadow p-6 space-y-4">
          <h2 className="text-lg font-semibold text-gray-900">Order Information</h2>

          <div className="grid grid-cols-1 md:grid-cols-2 gap-4">
            {/* Supplier */}
            <div>
              <label className="block text-sm font-medium text-gray-700 mb-1">
                Supplier <span className="text-red-500">*</span>
              </label>
              <select
                value={formData.supplier_id}
                onChange={(e) => setFormData({ ...formData, supplier_id: e.target.value })}
                disabled={isEditMode}
                className={`w-full px-3 py-2 border rounded-md focus:ring-2 focus:ring-blue-500 focus:border-transparent ${
                  isEditMode ? 'bg-gray-100 text-gray-500 cursor-not-allowed' : ''
                } ${errors.supplier_id ? 'border-red-500' : 'border-gray-300'}`}
              >
                <option value="">Select a supplier</option>
                {suppliersData?.map((supplier: Supplier) => (
                  <option key={supplier.id} value={supplier.id}>
                    {supplier.name} ({supplier.supplier_code})
                  </option>
                ))}
              </select>
              {isEditMode && (
                <p className="text-xs text-gray-500 mt-1">Supplier cannot be changed after the order is created.</p>
              )}
              {errors.supplier_id && <p className="text-red-500 text-sm mt-1">{errors.supplier_id}</p>}
            </div>

            {/* Order Date */}
            <div>
              <label className="block text-sm font-medium text-gray-700 mb-1">
                Order Date <span className="text-red-500">*</span>
              </label>
              <input
                type="date"
                value={formData.order_date}
                onChange={(e) => setFormData({ ...formData, order_date: e.target.value })}
                min={getTodayLocal()}
                disabled={isEditMode}
                className={`w-full px-3 py-2 border rounded-md focus:ring-2 focus:ring-blue-500 focus:border-transparent ${
                  isEditMode ? 'bg-gray-100 text-gray-500 cursor-not-allowed' : ''
                } ${errors.order_date ? 'border-red-500' : 'border-gray-300'}`}
              />
              {isEditMode && (
                <p className="text-xs text-gray-500 mt-1">Order date cannot be changed after the order is created.</p>
              )}
              {errors.order_date && <p className="text-red-500 text-sm mt-1">{errors.order_date}</p>}
            </div>

            {/* Expected Delivery Date */}
            <div>
              <label className="block text-sm font-medium text-gray-700 mb-1">
                Expected Delivery Date
              </label>
              <input
                type="date"
                value={formData.expected_delivery_date}
                onChange={(e) => setFormData({ ...formData, expected_delivery_date: e.target.value })}
                min={formData.order_date && formData.order_date > getTodayLocal() ? formData.order_date : getTodayLocal()}
                className={`w-full px-3 py-2 border rounded-md focus:ring-2 focus:ring-blue-500 focus:border-transparent ${
                  errors.expected_delivery_date ? 'border-red-500' : 'border-gray-300'
                }`}
              />
              {errors.expected_delivery_date && <p className="text-red-500 text-sm mt-1">{errors.expected_delivery_date}</p>}
            </div>

            {/* Notes */}
            <div className="md:col-span-2">
              <label className="block text-sm font-medium text-gray-700 mb-1">Notes</label>
              <textarea
                value={formData.notes}
                onChange={(e) => setFormData({ ...formData, notes: e.target.value })}
                rows={3}
                className="w-full px-3 py-2 border border-gray-300 rounded-md focus:ring-2 focus:ring-blue-500 focus:border-transparent"
                placeholder="Additional notes about this order..."
              />
            </div>
          </div>
        </div>

        {/* Items */}
        <div className="bg-white rounded-lg shadow p-6 space-y-4">
          <div className="flex items-center justify-between">
            <h2 className="text-lg font-semibold text-gray-900">Order Items</h2>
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

                <div className="grid grid-cols-1 md:grid-cols-4 gap-3">
                  {/* Product */}
                  <div>
                    <label className="block text-sm font-medium text-gray-700 mb-1">
                      Product <span className="text-red-500">*</span>
                    </label>
                    <select
                      value={item.product_variant_id || ''}
                      onChange={(e) => handleItemChange(index, 'product_variant_id', e.target.value)}
                      className={`w-full px-3 py-2 border rounded-md focus:ring-2 focus:ring-blue-500 focus:border-transparent ${
                        errors[`item_${index}_product`] ? 'border-red-500' : 'border-gray-300'
                      }`}
                    >
                      <option value="">Select product</option>
                      {productsData?.map((product: Product) => (
                        <option key={product.id} value={product.id}>
                          {product.name} ({product.sku})
                        </option>
                      ))}
                    </select>
                    {errors[`item_${index}_product`] && (
                      <p className="text-red-500 text-sm mt-1">{errors[`item_${index}_product`]}</p>
                    )}
                    {(() => {
                      const selected = (productsData || []).find(p => p.id === item.product_variant_id);
                      if (!selected) return null;
                      return (
                        <div className="mt-1 space-y-0.5 text-xs text-gray-500">
                          {selected.retail_price ? (
                            <div>Retail: ₹{Number(selected.retail_price).toFixed(2)}</div>
                          ) : null}
                          {selected.wholesale_price ? (
                            <div>Wholesale: ₹{Number(selected.wholesale_price).toFixed(2)}</div>
                          ) : null}
                          {selected.purchase_price ? (
                            <div>Purchase: ₹{Number(selected.purchase_price).toFixed(2)}</div>
                          ) : (
                            <div className="text-amber-600">No default purchase price set</div>
                          )}
                          {selected.content_quantity && selected.content_unit ? (
                            <div>Package: {Number(selected.content_quantity)} {selected.content_unit}</div>
                          ) : null}
                        </div>
                      );
                    })()}
                  </div>

                  {/* Quantity (number of packages) */}
                  <div>
                    <label className="block text-sm font-medium text-gray-700 mb-1">
                      Quantity <span className="text-red-500">*</span>
                    </label>
                    <input
                      type="number"
                      step="1"
                      min="1"
                      value={item.quantity_ordered}
                      onChange={(e) => handleItemChange(index, 'quantity_ordered', parseInt(e.target.value) || 1)}
                      className={`w-full px-3 py-2 border rounded-md focus:ring-2 focus:ring-blue-500 focus:border-transparent ${
                        errors[`item_${index}_qty`] ? 'border-red-500' : 'border-gray-300'
                      }`}
                    />
                    {errors[`item_${index}_qty`] && (
                      <p className="text-red-500 text-sm mt-1">{errors[`item_${index}_qty`]}</p>
                    )}
                  </div>

                  {/* Unit (packages) */}
                  <div>
                    <label className="block text-sm font-medium text-gray-700 mb-1">Unit</label>
                    <div className="px-3 py-2 bg-gray-50 border border-gray-300 rounded-md text-gray-900">
                      {item.unit || 'pieces'}
                    </div>
                    <p className="text-xs text-gray-500 mt-1">Counted as packages</p>
                  </div>

                  {/* Unit Price */}
                  <div>
                    <label className="block text-sm font-medium text-gray-700 mb-1">
                      Unit Price (₹) <span className="text-red-500">*</span>
                    </label>
                    <input
                      type="number"
                      step="0.01"
                      min="0.01"
                      value={item.unit_cost}
                      onChange={(e) => handleItemChange(index, 'unit_cost', parseFloat(e.target.value) || 0)}
                      className={`w-full px-3 py-2 border rounded-md focus:ring-2 focus:ring-blue-500 focus:border-transparent ${
                        errors[`item_${index}_cost`] ? 'border-red-500' : 'border-gray-300'
                      }`}
                    />
                    {errors[`item_${index}_cost`] && (
                      <p className="text-red-500 text-sm mt-1">{errors[`item_${index}_cost`]}</p>
                    )}
                  </div>

                  {/* Line Total */}
                  <div>
                    <label className="block text-sm font-medium text-gray-700 mb-1">Line Total</label>
                    <div className="px-3 py-2 bg-gray-50 border border-gray-300 rounded-md text-gray-900 font-medium">
                      ₹{(item.quantity_ordered * item.unit_cost).toFixed(2)}
                    </div>
                  </div>

                  {/* Notes */}
                  <div className="md:col-span-3">
                    <label className="block text-sm font-medium text-gray-700 mb-1">Notes</label>
                    <input
                      type="text"
                      value={item.notes || ''}
                      onChange={(e) => handleItemChange(index, 'notes', e.target.value)}
                      placeholder="Item notes"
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
              'Update Order'
            ) : (
              'Create Order'
            )}
          </button>
          <button
            type="button"
            onClick={() => navigate('/purchase/orders')}
            className="px-6 py-2 border border-gray-300 text-gray-700 rounded-md hover:bg-gray-50 font-medium"
          >
            Cancel
          </button>
        </div>
      </form>
    </div>
  );
};

export default PurchaseOrderFormPage;
