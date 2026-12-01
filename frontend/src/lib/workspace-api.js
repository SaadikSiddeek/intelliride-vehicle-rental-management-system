import axiosClient from "@/axios-client";

const url = path => "/workspace/" + path;
const options = signal => ({ signal, timeout: 15000, handleErrorsLocally: true, preserveIdentifierText: ["body", "preview", "name", "description"] });
export const workspaceGet = async (path, params, signal) =>
  (await axiosClient.get(url(path), { ...options(signal), params })).data;
export const workspacePost = async (path, data, signal) =>
  (await axiosClient.post(url(path), data, options(signal))).data;
export const workspacePatch = async (path, data, signal) =>
  (await axiosClient.patch(url(path), data, options(signal))).data;
export const notifyWorkspace = () => window.dispatchEvent(new Event("workspace-notifications-changed"));
export const messageDate = (value, options) => new Intl.DateTimeFormat("en-LK", options).format(new Date(value));
