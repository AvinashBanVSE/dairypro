import React, { useState } from 'react';
import { useQuery, useMutation, useQueryClient } from '@tanstack/react-query';
import { Shield, Check, X, AlertCircle, Plus, Trash2, Ban } from 'lucide-react';
import apiService from '@/services/api';
import toast from 'react-hot-toast'
import { formatIndianDate } from '@/lib/dateUtils'

;

interface User {
  id: string;
  name: string;
  email?: string;
  roles?: Array<{
    user_id: string;
    role: string;
    created_at: string;
  }>;
}

interface Permission {
  id: string;
  resource: string;
  action: string;
  permission: 'granted' | 'denied';
  permission_string: string;
  granted_by: {
    id: string;
    name: string;
  } | null;
  created_at: string;
}

interface AvailablePermission {
  resource: string;
  action: string;
  label: string;
  permission_string: string;
}

interface PermissionManagementProps {
  user: User;
  onClose: () => void;
}

export const PermissionManagement: React.FC<PermissionManagementProps> = ({ user, onClose }) => {
  const queryClient = useQueryClient();
  const [selectedResource, setSelectedResource] = useState<string>('product');

  // Fetch available resources
  const { data: resourcesData } = useQuery({
    queryKey: ['permission-resources'],
    queryFn: async () => {
      return await apiService.get('/permissions/resources');
    },
  });

  // Fetch available permissions for selected resource
  const { data: availablePermissionsData } = useQuery({
    queryKey: ['permission-available', selectedResource],
    queryFn: async () => {
      return await apiService.get(`/permissions/resources/${selectedResource}`);
    },
    enabled: !!selectedResource,
  });

  // Fetch user's current permissions
  const { data: userPermissionsData, isLoading } = useQuery({
    queryKey: ['user-permissions', user.id],
    queryFn: async () => {
      return await apiService.get(`/permissions/users/${user.id}`);
    },
  });

  // Grant permission mutation
  const grantMutation = useMutation({
    mutationFn: async ({ resource, action }: { resource: string; action: string }) => {
      return await apiService.post(`/permissions/users/${user.id}/grant`, {
        resource,
        action,
      });
    },
    onSuccess: () => {
      queryClient.invalidateQueries({ queryKey: ['user-permissions', user.id] });
      toast.success('Permission granted successfully!');
    },
    onError: (error: any) => {
      toast.error(error.response?.data?.message || 'Failed to grant permission');
    },
  });

  // Revoke permission mutation
  const revokeMutation = useMutation({
    mutationFn: async ({ resource, action }: { resource: string; action: string }) => {
      return await apiService.post(`/permissions/users/${user.id}/revoke`, {
        resource,
        action,
      });
    },
    onSuccess: () => {
      queryClient.invalidateQueries({ queryKey: ['user-permissions', user.id] });
      toast.success('Permission revoked successfully!');
    },
    onError: (error: any) => {
      toast.error(error.response?.data?.message || 'Failed to revoke permission');
    },
  });

  // Deny permission mutation
  const denyMutation = useMutation({
    mutationFn: async ({ resource, action }: { resource: string; action: string }) => {
      return await apiService.post(`/permissions/users/${user.id}/deny`, {
        resource,
        action,
      });
    },
    onSuccess: () => {
      queryClient.invalidateQueries({ queryKey: ['user-permissions', user.id] });
      toast.success('Permission denied successfully!');
    },
    onError: (error: any) => {
      toast.error(error.response?.data?.message || 'Failed to deny permission');
    },
  });

  // Clear denial mutation
  const clearDenialMutation = useMutation({
    mutationFn: async ({ resource, action }: { resource: string; action: string }) => {
      return await apiService.post(`/permissions/users/${user.id}/clear-denial`, {
        resource,
        action,
      });
    },
    onSuccess: () => {
      queryClient.invalidateQueries({ queryKey: ['user-permissions', user.id] });
      toast.success('Permission denial cleared successfully!');
    },
    onError: (error: any) => {
      toast.error(error.response?.data?.message || 'Failed to clear denial');
    },
  });

  const resources = (resourcesData as any)?.data?.resources || [];
  const availablePermissions = (availablePermissionsData as any)?.data?.permissions || [];
  const userPermissions: Permission[] = (userPermissionsData as any)?.data?.permissions || [];
  const userRoles = (userPermissionsData as any)?.data?.roles || (user.roles?.map(r => r.role) || []);

  // Check if user has a specific permission
  const hasPermission = (resource: string, action: string) => {
    return userPermissions.find(
      (p: Permission) =>
        p.resource === resource && p.action === action && p.permission === 'granted'
    );
  };

  // Check if user is denied a specific permission
  const isDenied = (resource: string, action: string) => {
    return userPermissions.find(
      (p: Permission) =>
        p.resource === resource && p.action === action && p.permission === 'denied'
    );
  };

  const handleGrant = (resource: string, action: string) => {
    grantMutation.mutate({ resource, action });
  };

  const handleRevoke = (resource: string, action: string) => {
    revokeMutation.mutate({ resource, action });
  };

  const handleDeny = (resource: string, action: string) => {
    denyMutation.mutate({ resource, action });
  };

  const handleClearDenial = (resource: string, action: string) => {
    clearDenialMutation.mutate({ resource, action });
  };

  return (
    <div className="fixed inset-0 bg-black bg-opacity-50 flex items-center justify-center z-50 p-4">
      <div className="bg-white rounded-lg shadow-xl max-w-5xl w-full max-h-[90vh] overflow-hidden flex flex-col">
        {/* Header */}
        <div className="bg-gradient-to-r from-indigo-600 to-purple-600 text-white px-6 py-4 flex items-center justify-between">
          <div className="flex items-center space-x-3">
            <Shield className="h-6 w-6" />
            <div>
              <h2 className="text-xl font-bold">Manage Permissions</h2>
              <p className="text-sm text-indigo-100">
                {user.name} ({user.email})
              </p>
            </div>
          </div>
          <button
            onClick={onClose}
            className="text-white hover:text-gray-200 transition-colors"
          >
            <X className="h-6 w-6" />
          </button>
        </div>

        {/* User Roles */}
        <div className="px-6 py-3 bg-gray-50 border-b border-gray-200">
          <div className="flex items-center space-x-2">
            <span className="text-sm font-medium text-gray-700">Current Roles:</span>
            <div className="flex gap-2">
              {userRoles.map((role: string) => (
                <span
                  key={role}
                  className="px-3 py-1 bg-blue-100 text-blue-800 rounded-full text-xs font-medium"
                >
                  {role}
                </span>
              ))}
            </div>
          </div>
        </div>

        {/* Content */}
        <div className="flex-1 overflow-y-auto p-6">
          {/* Resource Selector */}
          <div className="mb-6">
            <label className="block text-sm font-medium text-gray-700 mb-2">
              Select Model/Resource:
            </label>
            <select
              value={selectedResource}
              onChange={(e) => setSelectedResource(e.target.value)}
              className="w-full px-4 py-2 border border-gray-300 rounded-lg focus:ring-2 focus:ring-indigo-500 focus:border-indigo-500"
            >
              {resources.map((resource: any) => (
                <option key={resource.key} value={resource.key}>
                  {resource.label}
                </option>
              ))}
            </select>
          </div>

          {/* Info Box */}
          <div className="mb-6 p-4 bg-blue-50 border border-blue-200 rounded-lg">
            <div className="flex items-start space-x-3">
              <AlertCircle className="h-5 w-5 text-blue-600 mt-0.5" />
              <div className="text-sm text-blue-800">
                <p className="font-semibold mb-1">Permission Priority:</p>
                <ul className="space-y-1 ml-4 list-disc">
                  <li><strong>Explicit DENIAL</strong> - Always blocks (highest priority)</li>
                  <li><strong>Explicit GRANT</strong> - Allows access</li>
                  <li><strong>Role-Based</strong> - Falls back to role permissions</li>
                </ul>
              </div>
            </div>
          </div>

          {/* Permissions List */}
          {isLoading ? (
            <div className="text-center py-8">
              <div className="animate-spin rounded-full h-8 w-8 border-b-2 border-indigo-600 mx-auto"></div>
              <p className="text-gray-500 mt-2">Loading permissions...</p>
            </div>
          ) : (
            <div className="space-y-3">
              {availablePermissions.map((perm: AvailablePermission) => {
                const granted = hasPermission(perm.resource, perm.action);
                const denied = isDenied(perm.resource, perm.action);

                return (
                  <div
                    key={perm.permission_string}
                    className={`p-4 border rounded-lg transition-all ${
                      granted
                        ? 'border-green-300 bg-green-50'
                        : denied
                        ? 'border-red-300 bg-red-50'
                        : 'border-gray-200 bg-white hover:border-gray-300'
                    }`}
                  >
                    <div className="flex items-center justify-between">
                      <div className="flex-1">
                        <div className="flex items-center space-x-2">
                          <span className="font-medium text-gray-900">{perm.label}</span>
                          <code className="text-xs text-gray-500 bg-gray-100 px-2 py-1 rounded">
                            {perm.permission_string}
                          </code>
                        </div>
                        
                        {granted && (
                          <div className="mt-2 flex items-center space-x-2">
                            <Check className="h-4 w-4 text-green-600" />
                            <span className="text-sm text-green-700">
                              Granted by {granted.granted_by?.name || 'System'}
                            </span>
                            <span className="text-xs text-gray-500">
                              {formatIndianDate(granted.created_at)}
                            </span>
                          </div>
                        )}
                        
                        {denied && (
                          <div className="mt-2 flex items-center space-x-2">
                            <Ban className="h-4 w-4 text-red-600" />
                            <span className="text-sm text-red-700">
                              Explicitly denied - Overrides role permission
                            </span>
                          </div>
                        )}
                      </div>

                      <div className="flex items-center space-x-2">
                        {!granted && !denied && (
                          <>
                            <button
                              onClick={() => handleGrant(perm.resource, perm.action)}
                              disabled={grantMutation.isPending}
                              className="px-4 py-2 bg-green-600 text-white rounded-lg hover:bg-green-700 transition-colors disabled:opacity-50 flex items-center space-x-1"
                            >
                              <Plus className="h-4 w-4" />
                              <span>Grant</span>
                            </button>
                            <button
                              onClick={() => handleDeny(perm.resource, perm.action)}
                              disabled={denyMutation.isPending}
                              className="px-4 py-2 bg-red-600 text-white rounded-lg hover:bg-red-700 transition-colors disabled:opacity-50 flex items-center space-x-1"
                            >
                              <Ban className="h-4 w-4" />
                              <span>Deny</span>
                            </button>
                          </>
                        )}

                        {granted && (
                          <button
                            onClick={() => handleRevoke(perm.resource, perm.action)}
                            disabled={revokeMutation.isPending}
                            className="px-4 py-2 bg-gray-600 text-white rounded-lg hover:bg-gray-700 transition-colors disabled:opacity-50 flex items-center space-x-1"
                          >
                            <Trash2 className="h-4 w-4" />
                            <span>Revoke</span>
                          </button>
                        )}

                        {denied && (
                          <button
                            onClick={() => handleClearDenial(perm.resource, perm.action)}
                            disabled={clearDenialMutation.isPending}
                            className="px-4 py-2 bg-blue-600 text-white rounded-lg hover:bg-blue-700 transition-colors disabled:opacity-50 flex items-center space-x-1"
                          >
                            <X className="h-4 w-4" />
                            <span>Clear Denial</span>
                          </button>
                        )}
                      </div>
                    </div>
                  </div>
                );
              })}
            </div>
          )}
        </div>

        {/* Footer */}
        <div className="px-6 py-4 bg-gray-50 border-t border-gray-200 flex justify-end">
          <button
            onClick={onClose}
            className="px-6 py-2 bg-gray-600 text-white rounded-lg hover:bg-gray-700 transition-colors"
          >
            Close
          </button>
        </div>
      </div>
    </div>
  );
};
